<?php

namespace Tests\Feature\Api\V1;

use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\RoleName;
use App\Enums\Workplace;
use App\Http\Resources\Api\V1\EmployerJobResource;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\Location;
use App\Models\Role;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobExpirationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
        $this->travelTo(Carbon::parse('2026-07-13 12:00:00 UTC'));
    }

    public function test_due_published_and_paused_jobs_expire_once_while_other_states_remain_unchanged(): void
    {
        $employer = $this->employer();
        $company = $this->company($employer);
        $pastPublished = $this->job($company, $employer, JobStatus::Published, today()->subDay(), [
            'publicly_available_at' => now()->subHour(),
        ]);
        $pastPaused = $this->job($company, $employer, JobStatus::Paused, today()->subDay(), [
            'publicly_available_at' => now()->subHour(),
        ]);
        $today = $this->job($company, $employer, JobStatus::Published, today());
        $future = $this->job($company, $employer, JobStatus::Published, today()->addDay());
        $draft = $this->job($company, $employer, JobStatus::Draft, today()->subDay());
        $closed = $this->job($company, $employer, JobStatus::Closed, today()->subDay());
        $staleExpiredMarker = $this->job($company, $employer, JobStatus::Published, today()->addWeek(), [
            'expired_at' => now()->subHour(),
            'publicly_available_at' => now()->subHour(),
        ]);

        $this->assertFalse(Job::query()->publiclyVisible()->whereKey($staleExpiredMarker)->exists());
        $this->assertFalse($staleExpiredMarker->isPubliclyVisible());

        $this->artisan('jobs:expire', ['--chunk' => 1])
            ->expectsOutput('Expired 2 jobs.')
            ->assertSuccessful();

        foreach ([$pastPublished, $pastPaused] as $expiredJob) {
            $expiredJob->refresh();
            $this->assertSame(JobStatus::Closed, $expiredJob->status);
            $this->assertNull($expiredJob->publicly_available_at);
            $this->assertTrue($expiredJob->expired_at?->equalTo(now()) ?? false);
        }

        $this->assertSame(JobStatus::Published, $today->refresh()->status);
        $this->assertSame(JobStatus::Published, $future->refresh()->status);
        $this->assertSame(JobStatus::Draft, $draft->refresh()->status);
        $this->assertSame(JobStatus::Closed, $closed->refresh()->status);
        $this->assertSame(JobStatus::Published, $staleExpiredMarker->refresh()->status);

        foreach ([$today, $future, $draft, $closed] as $unchangedJob) {
            $this->assertNull($unchangedJob->expired_at);
        }

        $audits = AuditLog::query()->where('action', 'job.expired')->orderBy('auditable_id')->get();
        $this->assertCount(2, $audits);
        $this->assertEqualsCanonicalizing(
            [$pastPublished->id, $pastPaused->id],
            $audits->pluck('auditable_id')->all(),
        );
        $this->assertTrue($audits->every(fn (AuditLog $audit): bool => $audit->actor_id === null));

        $firstExpiredAt = $pastPublished->expired_at;
        $this->artisan('jobs:expire', ['--chunk' => 1])
            ->expectsOutput('Expired 0 jobs.')
            ->assertSuccessful();

        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertTrue($pastPublished->refresh()->expired_at?->equalTo($firstExpiredAt) ?? false);

        $expiredPayload = $this->resource($pastPublished);
        $this->assertSame(now()->toIso8601String(), $expiredPayload['expired_at']);
        $this->assertFalse($expiredPayload['is_public']);

        $todayPayload = $this->resource($today);
        $this->assertNull($todayPayload['expired_at']);
        $this->assertTrue($todayPayload['is_public']);
    }

    public function test_expiration_command_has_bounded_input_and_safe_schedule_guards(): void
    {
        $this->artisan('jobs:expire', ['--chunk' => 0])
            ->expectsOutput('The --chunk option must be an integer between 1 and 1000.')
            ->assertExitCode(2);

        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'jobs:expire'));

        $this->assertNotNull($event);
        $this->assertSame('5 * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }

    public function test_manual_publish_and_close_clear_stale_automatic_expiration_markers(): void
    {
        $employer = $this->employer();
        $company = $this->company($employer);
        $paused = $this->job($company, $employer, JobStatus::Paused, today()->addWeek(), [
            'expired_at' => now()->subHour(),
        ]);
        $draft = $this->job($company, $employer, JobStatus::Draft, today()->addWeek(), [
            'expired_at' => now()->subHour(),
        ]);
        Sanctum::actingAs($employer);

        $this->postJson('/api/v1/employer/jobs/'.$paused->id.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', JobStatus::Published->value)
            ->assertJsonPath('data.expired_at', null);

        $this->postJson('/api/v1/employer/jobs/'.$draft->id.'/close')
            ->assertOk()
            ->assertJsonPath('data.status', JobStatus::Closed->value)
            ->assertJsonPath('data.expired_at', null);

        $this->assertNull($paused->refresh()->expired_at);
        $this->assertNull($draft->refresh()->expired_at);
    }

    private function employer(): User
    {
        $role = Role::query()->where('name', RoleName::Employer->value)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function company(User $owner): Company
    {
        $company = Company::query()->create([
            'name' => 'Expiration Test Company',
            'slug' => 'expiration-test-company',
            'verification_status' => CompanyVerificationStatus::Verified,
            'verified_at' => now(),
        ]);
        $company->members()->attach($owner->id, ['role' => 'owner']);

        return $company;
    }

    /** @param array<string, mixed> $overrides */
    private function job(
        Company $company,
        User $creator,
        JobStatus $status,
        Carbon $expiresAt,
        array $overrides = [],
    ): Job {
        $job = Job::query()->create([
            'company_id' => $company->id,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->valueOrFail('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->valueOrFail('id'),
            'created_by' => $creator->id,
            'type' => JobType::Career,
            'status' => $status,
            'moderation_status' => JobModerationStatus::Approved,
            'workplace' => Workplace::Hybrid,
            'slug' => 'expiration-'.Str::lower(Str::random(12)),
            'title' => 'Expiration test job',
            'description' => 'A sufficiently detailed job description used to verify automatic expiration.',
            'published_at' => now()->subDay(),
            'publicly_available_at' => $status === JobStatus::Published ? now()->subHour() : null,
            'expires_at' => $expiresAt,
            ...$overrides,
        ]);

        $job->careerDetails()->create([
            'salary_min' => 2500,
            'salary_basis' => 'monthly',
            'employment_type' => 'full_time',
            'contract_type' => 'permanent',
            'seniority_level' => 'mid',
        ]);
        $job->skills()->attach(Skill::query()->where('slug', 'laravel')->valueOrFail('id'));

        return $job;
    }

    /** @return array<string, mixed> */
    private function resource(Job $job): array
    {
        return (new EmployerJobResource($job->refresh()->load([
            'company',
            'category',
            'location',
            'skills',
            'studentDetails',
            'careerDetails',
            'moderator',
        ])))->toArray(Request::create('/api/v1/employer/jobs/'.$job->id));
    }
}
