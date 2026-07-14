<?php

namespace Tests\Feature\Api\V1;

use App\Enums\AlertFrequency;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\RoleName;
use App\Enums\Workplace;
use App\Jobs\DeliverJobAlert;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobAlert;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Services\JobAlertMatcher;
use App\Services\JobAlertSchedule;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class CandidateDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
    }

    public function test_saved_jobs_are_candidate_only_visible_and_idempotent(): void
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $job = $this->job($this->company($employer), $employer);

        $this->getJson('/api/v1/candidate/saved-jobs')->assertUnauthorized();

        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/candidate/saved-jobs')->assertForbidden();

        Sanctum::actingAs($candidate);
        $this->putJson('/api/v1/candidate/saved-jobs/'.$job->slug)
            ->assertOk()
            ->assertJsonPath('data.job_id', $job->id)
            ->assertJsonPath('data.job.slug', $job->slug);
        $this->putJson('/api/v1/candidate/saved-jobs/'.$job->slug)->assertOk();
        $this->assertDatabaseCount('saved_jobs', 1);

        $this->getJson('/api/v1/candidate/saved-jobs/status?job_ids[]='.$job->id)
            ->assertOk()
            ->assertExactJson(['data' => ['saved_job_ids' => [$job->id]]]);
        $this->getJson('/api/v1/candidate/saved-jobs')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $job->delete();
        $this->getJson('/api/v1/candidate/saved-jobs')->assertJsonPath('meta.total', 0);
        $this->deleteJson('/api/v1/candidate/saved-jobs/'.$job->slug)->assertNoContent();
        $this->deleteJson('/api/v1/candidate/saved-jobs/'.$job->slug)->assertNoContent();
        $this->assertDatabaseCount('saved_jobs', 0);
    }

    public function test_only_public_jobs_can_be_saved_and_status_is_bounded(): void
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $hidden = $this->job($this->company($employer), $employer, [
            'moderation_status' => JobModerationStatus::Pending,
            'publicly_available_at' => null,
        ]);
        Sanctum::actingAs($candidate);

        $this->putJson('/api/v1/candidate/saved-jobs/'.$hidden->slug)->assertNotFound();
        $this->deleteJson('/api/v1/candidate/saved-jobs/'.$hidden->slug)->assertNoContent();
        $this->deleteJson('/api/v1/candidate/saved-jobs/neobstojec-oglas')->assertNoContent();
        $this->getJson('/api/v1/candidate/saved-jobs/status?'.http_build_query([
            'job_ids' => range(1, 51),
        ]))->assertUnprocessable()->assertJsonValidationErrors('job_ids');
    }

    public function test_alert_crud_is_normalized_owned_and_requires_verified_email(): void
    {
        $unverified = $this->user(RoleName::Candidate, verified: false);
        Sanctum::actingAs($unverified);
        $this->postJson('/api/v1/candidate/job-alerts', $this->alertPayload())
            ->assertForbidden();

        $candidate = $this->user(RoleName::Candidate);
        Sanctum::actingAs($candidate);
        $response = $this->postJson('/api/v1/candidate/job-alerts', $this->alertPayload())
            ->assertCreated()
            ->assertJsonPath('data.keywords', 'Laravel')
            ->assertJsonPath('data.frequency', AlertFrequency::Daily->value)
            ->assertJsonPath('data.category.slug', 'informacijska-tehnologija')
            ->assertJsonPath('data.location.slug', 'ljubljana');
        $alertId = $response->json('data.id');

        $this->getJson('/api/v1/candidate/job-alerts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('meta');

        $intruder = $this->user(RoleName::Candidate);
        Sanctum::actingAs($intruder);
        $this->patchJson('/api/v1/candidate/job-alerts/'.$alertId, ['name' => 'Tuja sprememba'])
            ->assertNotFound();

        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/job-alerts/'.$alertId, ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $candidate->forceFill(['email_verified_at' => null])->save();
        $this->patchJson('/api/v1/candidate/job-alerts/'.$alertId, ['is_active' => true])
            ->assertForbidden();
        $this->deleteJson('/api/v1/candidate/job-alerts/'.$alertId)->assertForbidden();
        $candidate->forceFill(['email_verified_at' => now()])->save();
        $this->deleteJson('/api/v1/candidate/job-alerts/'.$alertId)->assertNoContent();
    }

    public function test_alert_validation_and_per_candidate_quota_are_enforced(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        Sanctum::actingAs($candidate);

        $this->postJson('/api/v1/candidate/job-alerts', [
            ...$this->alertPayload(),
            'frequency' => 'hourly',
            'workplace' => 'anywhere',
            'category_id' => 999999,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['frequency', 'workplace', 'category_id']);

        foreach (range(1, 20) as $index) {
            $this->alert($candidate, ['name' => "Opozorilo {$index}"]);
        }

        $this->postJson('/api/v1/candidate/job-alerts', $this->alertPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alerts');
    }

    public function test_dispatch_command_only_queues_due_active_verified_alerts(): void
    {
        Queue::fake();
        $candidate = $this->user(RoleName::Candidate);
        $due = $this->alert($candidate, ['next_run_at' => now()->subMinute()]);
        $this->alert($candidate, ['next_run_at' => now()->addHour()]);
        $this->alert($candidate, ['is_active' => false, 'next_run_at' => now()->subMinute()]);
        $this->alert($this->user(RoleName::Candidate, verified: false), [
            'next_run_at' => now()->subMinute(),
        ]);

        $this->artisan('job-alerts:dispatch')->assertSuccessful();

        Queue::assertPushedOn('notifications', DeliverJobAlert::class);
        Queue::assertPushed(DeliverJobAlert::class, 1);
        Queue::assertPushed(DeliverJobAlert::class, fn (DeliverJobAlert $job): bool => $job->alertId === $due->id);
    }

    public function test_terminal_delivery_failure_defers_a_due_alert_instead_of_requeueing_each_minute(): void
    {
        Queue::fake();
        $candidate = $this->user(RoleName::Candidate);
        $due = $this->alert($candidate, ['next_run_at' => now()->subMinute()]);
        $future = $this->alert($candidate, ['next_run_at' => now()->addHour()]);

        (new DeliverJobAlert($due->id))->failed(new RuntimeException('SMTP unavailable'));
        (new DeliverJobAlert($future->id))->failed(new RuntimeException('Stale failed callback'));

        $this->assertTrue($due->refresh()->next_run_at->isAfter(now()->addHours(23)));
        $this->assertTrue($future->refresh()->next_run_at->isSameHour(now()->addHour()));

        $this->artisan('job-alerts:dispatch')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    public function test_delivery_is_bounded_drains_backlog_and_creates_readable_notifications(): void
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $company = $this->company($employer);
        $alert = $this->alert($candidate, [
            'next_run_at' => now()->subMinute(),
        ]);
        $alert->forceFill([
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ])->saveQuietly();

        foreach (range(1, 21) as $index) {
            $this->job($company, $employer, [
                'slug' => "alert-job-{$index}",
                'title' => "Laravel razvijalec {$index}",
                'publicly_available_at' => now()->subMinute(),
            ]);
        }

        $delivery = new DeliverJobAlert($alert->id);
        $delivery->handle(app(JobAlertMatcher::class), app(JobAlertSchedule::class));
        $this->assertDatabaseCount('job_alert_matches', 20);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame(20, $alert->refresh()->last_match_count);

        $this->travel(1)->seconds();
        $alert->forceFill(['next_run_at' => now()->subMinute()])->save();
        $delivery->handle(app(JobAlertMatcher::class), app(JobAlertSchedule::class));
        $this->assertDatabaseCount('job_alert_matches', 21);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(1, $alert->refresh()->last_match_count);

        $alert->forceFill(['next_run_at' => now()->subMinute()])->save();
        $delivery->handle(app(JobAlertMatcher::class), app(JobAlertSchedule::class));
        $this->assertDatabaseCount('job_alert_matches', 21);
        $this->assertDatabaseCount('notifications', 2);

        Sanctum::actingAs($candidate);
        $notification = $candidate->notifications()->latest()->firstOrFail();
        $this->postJson('/api/v1/candidate/notifications/not-a-uuid/read')->assertNotFound();
        $this->getJson('/api/v1/candidate/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.kind', 'job_alert_matches')
            ->assertJsonPath('data.0.alert_name', $alert->name)
            ->assertJsonPath('data.0.match_count', 1)
            ->assertJsonPath('data.0.jobs.0.url', '/jobs/alert-job-21');
        $this->postJson('/api/v1/candidate/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.id', $notification->id);
        $this->assertNotNull($notification->refresh()->read_at);

        Sanctum::actingAs($this->user(RoleName::Candidate));
        $this->postJson('/api/v1/candidate/notifications/'.$notification->id.'/read')
            ->assertNotFound();
    }

    public function test_public_visibility_requires_the_availability_timestamp(): void
    {
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer);
        $visible = $this->job($company, $employer, ['slug' => 'visible-job']);
        $future = $this->job($company, $employer, [
            'slug' => 'future-public-job',
            'publicly_available_at' => now()->addHour(),
        ]);
        $missing = $this->job($company, $employer, [
            'slug' => 'missing-public-job',
            'publicly_available_at' => null,
        ]);

        $this->assertTrue(Job::query()->publiclyVisible()->whereKey($visible)->exists());
        $this->assertFalse(Job::query()->publiclyVisible()->whereKey($future)->exists());
        $this->assertFalse(Job::query()->publiclyVisible()->whereKey($missing)->exists());
    }

    private function user(RoleName $roleName, bool $verified = true): User
    {
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }

    private function company(User $owner): Company
    {
        $company = Company::query()->create([
            'name' => 'Testno podjetje '.Str::random(6),
            'slug' => 'company-'.Str::lower(Str::random(10)),
            'verification_status' => CompanyVerificationStatus::Verified,
            'verified_at' => now(),
        ]);
        $company->members()->attach($owner->id, ['role' => 'owner']);

        return $company;
    }

    /** @param array<string, mixed> $overrides */
    private function job(Company $company, User $creator, array $overrides = []): Job
    {
        return Job::query()->create([
            'company_id' => $company->id,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'created_by' => $creator->id,
            'type' => JobType::Career,
            'status' => JobStatus::Published,
            'moderation_status' => JobModerationStatus::Approved,
            'workplace' => Workplace::Hybrid,
            'slug' => 'discovery-job-'.Str::lower(Str::random(10)),
            'title' => 'Laravel razvijalec',
            'description' => 'Dovolj dolg opis delovnega mesta za preizkus kandidatnega odkrivanja zaposlitev.',
            'featured' => false,
            'published_at' => now()->subHour(),
            'publicly_available_at' => now()->subMinute(),
            'expires_at' => today()->addMonth(),
            ...$overrides,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function alert(User $user, array $overrides = []): JobAlert
    {
        return JobAlert::query()->create([
            'user_id' => $user->id,
            'name' => 'Laravel v Ljubljani',
            'keywords' => 'Laravel',
            'job_type' => JobType::Career,
            'workplace' => Workplace::Hybrid,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'frequency' => AlertFrequency::Daily,
            'is_active' => true,
            'last_checked_at' => now(),
            'next_run_at' => now()->addDay(),
            'last_match_count' => 0,
            ...$overrides,
        ]);
    }

    /** @return array<string, mixed> */
    private function alertPayload(): array
    {
        return [
            'name' => 'Laravel v Ljubljani',
            'keywords' => '  Laravel  ',
            'job_type' => JobType::Career->value,
            'workplace' => Workplace::Hybrid->value,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'frequency' => AlertFrequency::Daily->value,
            'is_active' => true,
        ];
    }
}
