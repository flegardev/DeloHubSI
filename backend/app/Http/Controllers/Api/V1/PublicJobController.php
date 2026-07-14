<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\JobSearchIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PublicJobIndexRequest;
use App\Http\Resources\Api\V1\JobDetailResource;
use App\Http\Resources\Api\V1\JobSummaryResource;
use App\Models\CareerJobDetail;
use App\Models\Job;
use App\Models\StudentJobDetail;
use App\Services\Search\SearchCandidateResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Throwable;

class PublicJobController extends Controller
{
    private const RELATIONS = ['company', 'category', 'location', 'skills', 'studentDetails', 'careerDetails'];

    public function __construct(private readonly JobSearchIndex $searchIndex) {}

    public function index(PublicJobIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $query = $this->publicQuery();
        $searchMetadata = ['backend' => 'postgresql', 'suggestions' => []];
        $rankedIds = null;

        if (isset($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (isset($validated['workplace'])) {
            $query->where('workplace', $validated['workplace']);
        }

        $search = trim((string) ($validated['search'] ?? ''));

        if ($search !== '') {
            [$rankedIds, $searchMetadata] = $this->applyTextSearch($query, $search);
        }

        if (isset($validated['location'])) {
            $this->filterByReference($query, 'location', (string) $validated['location']);
        }

        if (isset($validated['category'])) {
            $this->filterByReference($query, 'category', (string) $validated['category']);
        }

        if (isset($validated['skill'])) {
            $this->filterByReference($query, 'skills', (string) $validated['skill']);
        }

        if (isset($validated['featured'])) {
            $query->where('featured', (bool) $validated['featured']);
        }

        if (isset($validated['published_after'])) {
            $query->whereDate('published_at', '>=', $validated['published_after']);
        }

        if (isset($validated['published_before'])) {
            $query->whereDate('published_at', '<=', $validated['published_before']);
        }

        $this->applyDetailFilters($query, $validated);
        $this->applySort($query, $validated, $rankedIds);

        $perPage = (int) ($validated['per_page'] ?? 12);
        $jobs = $query->paginate($perPage)->withQueryString();

        return JobSummaryResource::collection($jobs)->additional([
            'search' => $searchMetadata,
        ]);
    }

    public function show(string $slug): JobDetailResource
    {
        $job = $this->publicQuery()->where('slug', $slug)->firstOrFail();

        return new JobDetailResource($job);
    }

    /** @return Builder<Job> */
    private function publicQuery(): Builder
    {
        return Job::query()
            ->with(self::RELATIONS)
            ->publiclyVisible();
    }

    /** @param Builder<Job> $query */
    private function filterByReference(Builder $query, string $relation, string $value): void
    {
        $name = trim($value);
        $slug = Str::slug($name);

        $query->whereHas($relation, function (Builder $referenceQuery) use ($name, $slug): void {
            $referenceQuery
                ->where('slug', $slug)
                ->orWhereRaw('LOWER(name) = ?', [Str::lower($name)]);
        });
    }

    /**
     * @param  Builder<Job>  $query
     * @return array{0: list<int>|null, 1: array{backend: string, suggestions: list<string>}}
     */
    private function applyTextSearch(Builder $query, string $search): array
    {
        try {
            if ($this->searchIndex->isHealthy()) {
                $result = $this->searchIndex->search(
                    $search,
                    min(1000, max(1, (int) config('search.candidate_limit', 500))),
                );
                $this->constrainToSearchCandidates($query, $result);

                return [$result->jobIds, [
                    'backend' => 'elasticsearch',
                    'suggestions' => $result->suggestions,
                ]];
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        $this->applyDatabaseTextSearch($query, $search);

        return [null, ['backend' => 'postgresql', 'suggestions' => []]];
    }

    /** @param Builder<Job> $query */
    private function constrainToSearchCandidates(Builder $query, SearchCandidateResult $result): void
    {
        if ($result->jobIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereKey($result->jobIds);
    }

    /** @param Builder<Job> $query */
    private function applyDatabaseTextSearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $searchQuery) use ($search): void {
            $searchQuery
                ->whereLike('title', "%{$search}%", caseSensitive: false)
                ->orWhereLike('description', "%{$search}%", caseSensitive: false)
                ->orWhereHas('company', fn (Builder $companyQuery): Builder => $companyQuery
                    ->whereLike('name', "%{$search}%", caseSensitive: false))
                ->orWhereHas('skills', fn (Builder $skillQuery): Builder => $skillQuery
                    ->whereLike('name', "%{$search}%", caseSensitive: false));
        });
    }

    /**
     * @param  Builder<Job>  $query
     * @param  array<string, mixed>  $validated
     */
    private function applyDetailFilters(Builder $query, array $validated): void
    {
        if (isset($validated['seniority'])) {
            $query->whereHas('careerDetails', fn (Builder $details): Builder => $details
                ->where('seniority_level', $validated['seniority']));
        }

        if (isset($validated['contract'])) {
            $query->whereHas('careerDetails', fn (Builder $details): Builder => $details
                ->where('contract_type', $validated['contract']));
        }

        if (! isset($validated['min_compensation']) && ! isset($validated['max_compensation'])) {
            return;
        }

        $relation = $validated['type'] === 'student' ? 'studentDetails' : 'careerDetails';
        $query->whereHas($relation, function (Builder $details) use ($validated, $relation): void {
            if ($relation === 'studentDetails') {
                if (isset($validated['min_compensation'])) {
                    $details->where('gross_hourly_rate', '>=', (float) $validated['min_compensation']);
                }

                if (isset($validated['max_compensation'])) {
                    $details->where('gross_hourly_rate', '<=', (float) $validated['max_compensation']);
                }

                return;
            }

            if (isset($validated['min_compensation'])) {
                $minimum = (float) $validated['min_compensation'];
                $details->where(function (Builder $salary) use ($minimum): void {
                    $salary->where('salary_max', '>=', $minimum)
                        ->orWhere(function (Builder $minimumOnly) use ($minimum): void {
                            $minimumOnly->whereNull('salary_max')->where('salary_min', '>=', $minimum);
                        });
                });
            }

            if (isset($validated['max_compensation'])) {
                $details->where('salary_min', '<=', (float) $validated['max_compensation']);
            }
        });
    }

    /**
     * @param  Builder<Job>  $query
     * @param  array<string, mixed>  $validated
     * @param  list<int>|null  $rankedIds
     */
    private function applySort(Builder $query, array $validated, ?array $rankedIds): void
    {
        $sort = (string) ($validated['sort'] ?? ($rankedIds === null ? 'date' : 'relevance'));
        $direction = (string) ($validated['direction'] ?? 'desc');

        if ($sort === 'relevance' && $rankedIds !== null && $rankedIds !== []) {
            $cases = collect($rankedIds)
                ->map(fn (int $id, int $rank): string => 'WHEN ? THEN '.$rank)
                ->implode(' ');
            $query->orderByRaw("CASE jobs.id {$cases} ELSE ".count($rankedIds).' END', $rankedIds)
                ->orderByDesc('featured')
                ->orderByDesc('published_at')
                ->orderByDesc('id');

            return;
        }

        if ($sort === 'compensation') {
            $compensation = $validated['type'] === 'student'
                ? StudentJobDetail::query()
                    ->select('gross_hourly_rate')
                    ->whereColumn('student_job_details.job_id', 'jobs.id')
                : CareerJobDetail::query()
                    ->select('salary_min')
                    ->whereColumn('career_job_details.job_id', 'jobs.id');
            $query->orderBy($compensation, $direction)
                ->orderByDesc('published_at')
                ->orderByDesc('id');

            return;
        }

        $query->orderByDesc('featured')
            ->orderBy('published_at', $direction)
            ->orderBy('id', $direction);
    }
}
