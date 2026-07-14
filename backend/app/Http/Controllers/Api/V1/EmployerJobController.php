<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreJobRequest;
use App\Http\Requests\Api\V1\UpdateJobRequest;
use App\Http\Resources\Api\V1\EmployerJobResource;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\JobPublishability;
use App\Services\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EmployerJobController extends Controller
{
    private const RELATIONS = ['company', 'category', 'location', 'skills', 'studentDetails', 'careerDetails', 'moderator'];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly JobPublishability $publishability,
        private readonly PlatformSettings $settings,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $this->user($request);
        Gate::authorize('viewAny', Job::class);
        $query = Job::query()->with(self::RELATIONS)->withCount('applications');

        if (! $user->hasRole(RoleName::Admin)) {
            $query->whereHas('company.members', fn ($members) => $members->whereKey($user->id));
        }

        return EmployerJobResource::collection(
            $query->latest()->paginate(20)->withQueryString(),
        );
    }

    public function store(StoreJobRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validated();
        $company = Company::query()->findOrFail($validated['company_id']);
        Gate::authorize('createJob', $company);

        $job = DB::transaction(function () use ($user, $validated): Job {
            $job = Job::query()->create([
                'company_id' => $validated['company_id'],
                'category_id' => $validated['category_id'],
                'location_id' => $validated['location_id'],
                'created_by' => $user->id,
                'type' => $validated['type'],
                'status' => JobStatus::Draft,
                'moderation_status' => JobModerationStatus::Pending,
                'workplace' => $validated['workplace'],
                'slug' => $this->uniqueSlug((string) $validated['title']),
                'title' => $validated['title'],
                'description' => $validated['description'],
                'expires_at' => array_key_exists('expires_at', $validated)
                    ? $validated['expires_at']
                    : today()->addDays($this->settings->integer('job_default_expiry_days')),
            ]);

            $this->saveDetails($job, $validated);
            $job->skills()->sync($validated['skill_ids']);

            return $job;
        });

        return (new EmployerJobResource($job->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Job $job): EmployerJobResource
    {
        Gate::authorize('view', $job);

        return new EmployerJobResource($job->load(self::RELATIONS));
    }

    public function update(UpdateJobRequest $request, Job $job): EmployerJobResource
    {
        Gate::authorize('update', $job);
        $validated = $request->validated();
        $user = $this->user($request);

        DB::transaction(function () use ($job, $validated, $user): void {
            $locked = Job::query()->lockForUpdate()->findOrFail($job->id);
            $requiresRemoderation = $locked->status === JobStatus::Published
                && $locked->moderation_status === JobModerationStatus::Approved
                && $validated !== [];

            $locked->update(Arr::only($validated, [
                'title',
                'description',
                'category_id',
                'location_id',
                'workplace',
                'expires_at',
            ]));

            $this->saveDetails($locked, $validated);

            if (array_key_exists('skill_ids', $validated)) {
                $locked->skills()->sync($validated['skill_ids']);
            }

            if ($locked->status === JobStatus::Published) {
                $locked->unsetRelation('company');
                $locked->unsetRelation('skills');
                $locked->unsetRelation('studentDetails');
                $locked->unsetRelation('careerDetails');
                $this->publishability->assert($locked);
            }

            if ($requiresRemoderation) {
                $locked->forceFill([
                    'moderation_status' => JobModerationStatus::Pending,
                    'moderated_by' => null,
                    'moderated_at' => null,
                    'moderation_note' => null,
                    'publicly_available_at' => null,
                ])->save();
                $this->auditLogger->record(
                    $user,
                    'job.moderation.reset',
                    $locked,
                    ['from' => 'approved', 'to' => 'pending'],
                );
            }
        });

        return new EmployerJobResource($job->refresh()->load(self::RELATIONS));
    }

    public function destroy(Job $job): Response
    {
        Gate::authorize('delete', $job);

        if ($job->applications()->exists()) {
            throw ValidationException::withMessages([
                'job' => ['A job with applications cannot be deleted. Close it instead.'],
            ]);
        }

        $job->delete();

        return response()->noContent();
    }

    public function publish(Request $request, Job $job): EmployerJobResource
    {
        Gate::authorize('changeStatus', $job);
        $user = $this->user($request);

        DB::transaction(function () use ($job, $user): void {
            $locked = Job::query()->with(self::RELATIONS)->lockForUpdate()->findOrFail($job->id);

            if ($locked->status === JobStatus::Published) {
                return;
            }

            if (! in_array($locked->status, [JobStatus::Draft, JobStatus::Paused], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Only draft or paused jobs can be published.'],
                ]);
            }

            $this->publishability->assert($locked);
            $fromModeration = $locked->moderation_status;
            $locked->forceFill([
                'status' => JobStatus::Published,
                'moderation_status' => JobModerationStatus::Pending,
                'moderated_by' => null,
                'moderated_at' => null,
                'moderation_note' => null,
                'published_at' => $locked->published_at ?? now(),
                'publicly_available_at' => null,
                'expired_at' => null,
            ])->save();
            $this->auditLogger->record(
                $user,
                'job.moderation.submitted',
                $locked,
                ['from' => $fromModeration->value, 'to' => 'pending'],
            );
        });

        return new EmployerJobResource($job->refresh()->load(self::RELATIONS));
    }

    public function pause(Job $job): EmployerJobResource
    {
        Gate::authorize('changeStatus', $job);

        if ($job->status === JobStatus::Paused) {
            return new EmployerJobResource($job->load(self::RELATIONS));
        }

        if ($job->status !== JobStatus::Published) {
            throw ValidationException::withMessages([
                'status' => ['Only published jobs can be paused.'],
            ]);
        }

        $job->forceFill([
            'status' => JobStatus::Paused,
            'publicly_available_at' => null,
        ])->save();

        return new EmployerJobResource($job->refresh()->load(self::RELATIONS));
    }

    public function close(Job $job): EmployerJobResource
    {
        Gate::authorize('changeStatus', $job);

        if ($job->status !== JobStatus::Closed) {
            $job->forceFill([
                'status' => JobStatus::Closed,
                'publicly_available_at' => null,
                'expired_at' => null,
            ])->save();
        }

        return new EmployerJobResource($job->refresh()->load(self::RELATIONS));
    }

    public function duplicate(Request $request, Job $job): JsonResponse
    {
        Gate::authorize('update', $job);
        $user = $this->user($request);
        $job->loadMissing(self::RELATIONS);

        $duplicate = DB::transaction(function () use ($job, $user): Job {
            $copy = $job->replicate([
                'slug',
                'status',
                'moderation_status',
                'moderated_by',
                'moderated_at',
                'moderation_note',
                'published_at',
                'publicly_available_at',
                'expired_at',
            ]);
            $copy->forceFill([
                'created_by' => $user->id,
                'slug' => $this->uniqueSlug($job->title.' copy'),
                'title' => Str::limit($job->title.' (copy)', 180, ''),
                'status' => JobStatus::Draft,
                'moderation_status' => JobModerationStatus::Pending,
                'moderated_by' => null,
                'moderated_at' => null,
                'moderation_note' => null,
                'published_at' => null,
                'publicly_available_at' => null,
                'expired_at' => null,
            ])->save();

            if ($job->studentDetails !== null) {
                $copy->studentDetails()->create(Arr::except($job->studentDetails->toArray(), [
                    'id', 'job_id', 'created_at', 'updated_at',
                ]));
            }

            if ($job->careerDetails !== null) {
                $copy->careerDetails()->create(Arr::except($job->careerDetails->toArray(), [
                    'id', 'job_id', 'created_at', 'updated_at',
                ]));
            }

            $copy->skills()->sync($job->skills->modelKeys());
            $this->auditLogger->record(
                $user,
                'job.duplicated',
                $copy,
                ['source_job_id' => $job->id],
            );

            return $copy;
        });

        return (new EmployerJobResource($duplicate->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function analytics(Request $request, Job $job): JsonResponse
    {
        Gate::authorize('view', $job);
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:7', 'max:365'],
        ]);
        $days = (int) ($validated['days'] ?? 30);
        $start = today()->subDays($days - 1);
        $viewMetrics = $job->dailyMetrics()
            ->whereDate('metric_date', '>=', $start)
            ->get();
        $viewCounts = [];

        foreach ($viewMetrics as $metric) {
            $viewCounts[$metric->metric_date->toDateString()] = $metric->views;
        }

        $applicationMetrics = DB::table('applications')
            ->where('job_id', $job->id)
            ->whereDate('submitted_at', '>=', $start)
            ->selectRaw('DATE(submitted_at) AS metric_date, COUNT(*) AS aggregate')
            ->groupByRaw('DATE(submitted_at)')
            ->get();
        /** @var array<string, int> $applicationCounts */
        $applicationCounts = [];

        /** @var object{metric_date: string, aggregate: int|string} $metric */
        foreach ($applicationMetrics as $metric) {
            $applicationCounts[$metric->metric_date] = (int) $metric->aggregate;
        }

        $daily = collect(range(0, $days - 1))->map(function (int $offset) use ($start, $viewCounts, $applicationCounts): array {
            $date = $start->copy()->addDays($offset)->toDateString();

            return [
                'date' => $date,
                'views' => $viewCounts[$date] ?? 0,
                'applications' => $applicationCounts[$date] ?? 0,
            ];
        });
        $views = (int) $daily->sum('views');
        $applications = (int) $daily->sum('applications');
        $statusBreakdown = $job->applications()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count): int => (int) $count);

        return response()->json(['data' => [
            'job_id' => $job->id,
            'range_days' => $days,
            'views' => $views,
            'applications' => $applications,
            'conversion_rate' => $views === 0 ? null : round(($applications / $views) * 100, 2),
            'status_breakdown' => $statusBreakdown,
            'daily' => $daily,
        ]]);
    }

    /** @param array<string, mixed> $validated */
    private function saveDetails(Job $job, array $validated): void
    {
        if ($job->type === JobType::Student && isset($validated['student_details'])) {
            /** @var array<string, mixed> $details */
            $details = $validated['student_details'];
            $job->studentDetails()->updateOrCreate([], $details);
        }

        if ($job->type === JobType::Career && isset($validated['career_details'])) {
            /** @var array<string, mixed> $details */
            $details = $validated['career_details'];
            $job->careerDetails()->updateOrCreate([], $details);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'job';
        $slug = $base;
        $suffix = 2;

        while (Job::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
