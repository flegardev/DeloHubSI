<?php

namespace Tests\Feature;

use App\Contracts\JobSearchIndex;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\Workplace;
use App\Jobs\SyncJobSearchDocument;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\Location;
use App\Models\Skill;
use App\Models\User;
use App\Services\Search\ElasticsearchJobSearchIndex;
use App\Services\Search\JobSearchProjector;
use App\Services\Search\SearchCandidateResult;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class JobSearchBackboneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('search.enabled', false);
        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_elasticsearch_adapter_uses_real_rest_contracts_with_auth_and_suggestions(): void
    {
        config()->set([
            'search.enabled' => true,
            'search.url' => 'https://search.example.test',
            'search.index' => 'delo_hub_jobs_test',
            'search.username' => 'indexer',
            'search.password' => 'secret',
            'search.verify_tls' => true,
        ]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/_cluster/health')) {
                return Http::response(['status' => 'green']);
            }

            if (str_ends_with($request->url(), '/_search')) {
                return Http::response([
                    'hits' => ['hits' => [
                        ['_source' => ['id' => 7]],
                        ['_id' => '5'],
                    ]],
                    'suggest' => ['job_title' => [[
                        'options' => [['text' => 'Laravel razvijalec']],
                    ]]],
                ]);
            }

            if ($request->method() === 'DELETE') {
                return Http::response(['result' => 'not_found'], 404);
            }

            return Http::response(['acknowledged' => true]);
        });

        $index = new ElasticsearchJobSearchIndex;
        $this->assertTrue($index->isHealthy());
        $result = $index->search('Larvel', 25);
        $index->upsert(7, ['id' => 7, 'title' => 'Laravel razvijalec']);
        $index->delete(8);
        $index->recreate();

        $this->assertSame([7, 5], $result->jobIds);
        $this->assertSame(['Laravel razvijalec'], $result->suggestions);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/delo_hub_jobs_test/_search')
            && $request['query']['multi_match']['fuzziness'] === 'AUTO'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('indexer:secret')));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/delo_hub_jobs_test/_doc/7')
            && $request['id'] === 7);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/delo_hub_jobs_test')
            && $request['mappings']['dynamic'] === 'strict');
    }

    public function test_projector_indexes_only_public_fields_and_deletes_closed_jobs(): void
    {
        $owner = User::factory()->create();
        $company = $this->company($owner);
        $job = $this->job($company, $owner, 'Public PHP engineer', JobStatus::Published, [
            'seniority_level' => 'senior',
            'contract_type' => 'fixed_term',
        ]);
        $index = new RecordingJobSearchIndex;
        $this->app->instance(JobSearchIndex::class, $index);
        config()->set('search.enabled', true);

        app(JobSearchProjector::class)->sync($job->id);

        $document = $index->documents[$job->id];
        $this->assertSame($job->id, $document['id']);
        $this->assertSame('Public PHP engineer', $document['title']);
        $this->assertSame(['laravel'], $document['skill_slugs']);
        $this->assertSame('senior', $document['seniority_level']);
        $this->assertArrayNotHasKey('created_by', $document);
        $this->assertArrayNotHasKey('email', $document);
        $this->assertArrayNotHasKey('applications', $document);

        $job->forceFill(['status' => JobStatus::Closed])->saveQuietly();
        app(JobSearchProjector::class)->sync($job->id);
        $this->assertContains($job->id, $index->deletedIds);
    }

    public function test_public_search_hydrates_ranked_ids_through_postgresql_visibility_and_filters(): void
    {
        $owner = User::factory()->create();
        $company = $this->company($owner);
        $first = $this->job($company, $owner, 'First Laravel engineer', JobStatus::Published, [
            'salary_min' => 2800,
            'salary_max' => 4200,
            'seniority_level' => 'senior',
            'contract_type' => 'fixed_term',
        ]);
        $second = $this->job($company, $owner, 'Second Laravel engineer', JobStatus::Published, [
            'salary_min' => 1800,
            'salary_max' => 2400,
            'seniority_level' => 'mid',
            'contract_type' => 'permanent',
        ]);
        $hidden = $this->job($company, $owner, 'Hidden engineer', JobStatus::Draft);
        $index = new RecordingJobSearchIndex;
        $index->searchResult = new SearchCandidateResult(
            [$second->id, $hidden->id, $first->id],
            ['Laravel engineer'],
        );
        $this->app->instance(JobSearchIndex::class, $index);
        config()->set('search.enabled', true);

        $this->getJson('/api/v1/jobs?search=engineer')
            ->assertOk()
            ->assertJsonPath('search.backend', 'elasticsearch')
            ->assertJsonPath('search.suggestions.0', 'Laravel engineer')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id);

        $after = today()->subDay()->toDateString();
        $before = today()->addDay()->toDateString();
        $this->getJson("/api/v1/jobs?search=engineer&type=career&skill=laravel&seniority=senior&contract=fixed_term&min_compensation=3000&max_compensation=5000&published_after={$after}&published_before={$before}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $first->id);
    }

    public function test_unhealthy_or_empty_elasticsearch_has_safe_distinct_fallback_behavior(): void
    {
        $owner = User::factory()->create();
        $company = $this->company($owner);
        $job = $this->job($company, $owner, 'Fallback database engineer', JobStatus::Published);
        $index = new RecordingJobSearchIndex;
        $index->healthy = false;
        $this->app->instance(JobSearchIndex::class, $index);
        config()->set('search.enabled', true);

        $this->getJson('/api/v1/jobs?search=Fallback')
            ->assertOk()
            ->assertJsonPath('search.backend', 'postgresql')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $job->id);

        $index->healthy = true;
        $index->searchResult = new SearchCandidateResult([]);

        $this->getJson('/api/v1/jobs?search=Fallback')
            ->assertOk()
            ->assertJsonPath('search.backend', 'elasticsearch')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_advanced_filters_require_a_compatible_job_type(): void
    {
        $this->getJson('/api/v1/jobs?min_compensation=10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->getJson('/api/v1/jobs?type=student&seniority=senior')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('seniority');

        $this->getJson('/api/v1/jobs?sort=compensation')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    public function test_search_projection_is_queued_and_rebuild_command_only_indexes_public_jobs(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $company = $this->company($owner);
        $public = $this->job($company, $owner, 'Indexed engineer', JobStatus::Published);
        $hidden = $this->job($company, $owner, 'Private draft', JobStatus::Draft);

        Queue::assertPushedOn('search', SyncJobSearchDocument::class);

        $index = new RecordingJobSearchIndex;
        $this->app->instance(JobSearchIndex::class, $index);
        config()->set('search.enabled', true);
        $this->artisan('jobs:search-rebuild --chunk=1')->assertSuccessful();

        $this->assertTrue($index->recreated);
        $this->assertArrayHasKey($public->id, $index->documents);
        $this->assertArrayNotHasKey($hidden->id, $index->documents);
    }

    private function company(User $owner): Company
    {
        $company = Company::query()->create([
            'name' => 'Search Test Company',
            'slug' => 'search-test-company-'.Str::lower(Str::random(6)),
            'verification_status' => CompanyVerificationStatus::Verified,
            'verified_at' => now(),
        ]);
        $company->members()->attach($owner->id, ['role' => 'owner']);

        return $company;
    }

    /** @param array<string, int|string> $details */
    private function job(
        Company $company,
        User $owner,
        string $title,
        JobStatus $status,
        array $details = [],
    ): Job {
        $job = Job::query()->create([
            'company_id' => $company->id,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'created_by' => $owner->id,
            'type' => JobType::Career,
            'status' => $status,
            'moderation_status' => $status === JobStatus::Published
                ? JobModerationStatus::Approved
                : JobModerationStatus::Pending,
            'workplace' => Workplace::Hybrid,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'title' => $title,
            'description' => 'A sufficiently detailed job description for reliable public search testing.',
            'published_at' => $status === JobStatus::Published ? now()->subMinute() : null,
            'publicly_available_at' => $status === JobStatus::Published ? now()->subMinute() : null,
            'expires_at' => today()->addMonth(),
        ]);
        $job->careerDetails()->create([
            'salary_min' => $details['salary_min'] ?? 2500,
            'salary_max' => $details['salary_max'] ?? 3500,
            'salary_basis' => 'monthly',
            'salary_type' => 'gross',
            'employment_type' => 'full_time',
            'contract_type' => $details['contract_type'] ?? 'permanent',
            'seniority_level' => $details['seniority_level'] ?? 'mid',
        ]);
        $job->skills()->attach(Skill::query()->where('slug', 'laravel')->value('id'));

        return $job;
    }
}

final class RecordingJobSearchIndex implements JobSearchIndex
{
    public bool $healthy = true;

    public SearchCandidateResult $searchResult;

    /** @var array<int, array<string, mixed>> */
    public array $documents = [];

    /** @var list<int> */
    public array $deletedIds = [];

    public bool $recreated = false;

    public function __construct()
    {
        $this->searchResult = new SearchCandidateResult([]);
    }

    public function isHealthy(): bool
    {
        return $this->healthy;
    }

    public function search(string $text, int $limit): SearchCandidateResult
    {
        return $this->searchResult;
    }

    public function upsert(int $jobId, array $document): void
    {
        $this->documents[$jobId] = $document;
    }

    public function delete(int $jobId): void
    {
        $this->deletedIds[] = $jobId;
        unset($this->documents[$jobId]);
    }

    public function recreate(): void
    {
        $this->recreated = true;
        $this->documents = [];
        $this->deletedIds = [];
    }
}
