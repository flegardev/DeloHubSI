<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApplicationStatus;
use App\Enums\CandidateProfileType;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\RoleName;
use App\Enums\Workplace;
use App\Models\CandidateProfile;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Location;
use App\Models\Resume;
use App\Models\Role;
use App\Models\Skill;
use App\Models\User;
use App\Notifications\ApplicationMessageNotification;
use App\Services\PlatformSettings;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
        Storage::fake('local');
    }

    public function test_candidate_and_employer_can_message_on_owned_active_application_only(): void
    {
        Notification::fake();
        [$employer, $candidate, $application] = $this->application();

        Sanctum::actingAs($employer);
        $response = $this->postJson("/api/v1/applications/{$application->id}/messages", [
            'body' => '  Ali ste na voljo za razgovor v sredo?  ',
        ])->assertCreated()
            ->assertJsonPath('data.body', 'Ali ste na voljo za razgovor v sredo?')
            ->assertJsonPath('data.sender.id', $employer->id);
        $messageId = $response->json('data.id');
        Notification::assertSentTo($candidate, ApplicationMessageNotification::class);

        Sanctum::actingAs($candidate);
        $this->getJson("/api/v1/applications/{$application->id}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.id', $messageId)
            ->assertJsonPath('data.0.sender.role', RoleName::Employer->value);
        $this->assertDatabaseMissing('application_messages', [
            'id' => $messageId,
            'read_at' => null,
        ]);

        Sanctum::actingAs($this->user(RoleName::Candidate));
        $this->getJson("/api/v1/applications/{$application->id}/messages")->assertForbidden();

        $application->forceFill(['status' => ApplicationStatus::Rejected])->save();
        Sanctum::actingAs($employer);
        $this->postJson("/api/v1/applications/{$application->id}/messages", [
            'body' => 'This must not be delivered.',
        ])->assertForbidden();
        $this->assertDatabaseCount('application_messages', 1);
    }

    public function test_reports_are_deduplicated_reviewable_and_audited(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        $admin = $this->user(RoleName::Admin);
        $job = $this->job($this->user(RoleName::Employer));
        Sanctum::actingAs($candidate);
        $payload = [
            'target_type' => 'job',
            'target_id' => $job->id,
            'category' => 'fraud',
            'details' => 'Kontaktni podatki in opis kažejo na lažno ponudbo za delo.',
        ];

        $response = $this->postJson('/api/v1/reports', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.category', 'fraud');
        $reportId = $response->json('data.id');
        $this->postJson('/api/v1/reports', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('report');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/reports?status=open')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reportId)
            ->assertJsonPath('data.0.reporter.id', $candidate->id);
        $this->patchJson("/api/v1/admin/reports/{$reportId}", [
            'status' => 'resolved',
            'resolution_note' => 'Ponudba je bila preverjena in odstranjena iz javnega prikaza.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        $this->assertDatabaseHas('reports', [
            'id' => $reportId,
            'active_key' => null,
            'resolved_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'report.status_changed',
        ]);
    }

    public function test_admin_suspension_revokes_access_tokens_and_can_be_lifted(): void
    {
        $admin = $this->user(RoleName::Admin);
        $candidate = $this->user(RoleName::Candidate, ['email' => 'suspend@example.test']);
        $candidate->createToken('active-session');
        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/admin/users/{$candidate->id}/suspension", [
            'reason' => 'Potrjen poskus prevare in zlorabe komunikacijskega sistema.',
        ])->assertOk()
            ->assertJsonPath('data.suspension_reason', 'Potrjen poskus prevare in zlorabe komunikacijskega sistema.');
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $candidate->id]);

        Sanctum::actingAs($candidate->fresh());
        $this->getJson('/api/v1/candidate/profile')
            ->assertStatus(423)
            ->assertJsonPath('code', 'account_suspended');
        $this->postJson('/api/v1/auth/login', [
            'email' => 'suspend@example.test',
            'password' => 'password',
        ])->assertStatus(423)
            ->assertJsonPath('code', 'account_suspended');

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/v1/admin/users/{$candidate->id}/suspension")
            ->assertOk()
            ->assertJsonPath('data.suspended_at', null);
        $this->postJson('/api/v1/auth/login', [
            'email' => 'suspend@example.test',
            'password' => 'password',
        ])->assertOk();
    }

    public function test_public_views_and_applications_feed_owned_analytics_and_job_duplication(): void
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $profile = $this->profile($candidate);
        $resume = $this->resume($profile);
        $job = $this->job($employer);

        $this->getJson("/api/v1/jobs/{$job->slug}")->assertOk();
        $this->getJson("/api/v1/jobs/{$job->slug}")->assertOk();

        Sanctum::actingAs($candidate);
        $this->postJson("/api/v1/jobs/{$job->slug}/applications", [
            'resume_id' => $resume->id,
            'cover_message' => 'Z veseljem se prijavljam na objavljeno delovno mesto.',
        ])->assertCreated();

        Sanctum::actingAs($employer);
        $this->getJson("/api/v1/employer/jobs/{$job->id}/analytics?days=30")
            ->assertOk()
            ->assertJsonPath('data.views', 2)
            ->assertJsonPath('data.applications', 1)
            ->assertJsonPath('data.conversion_rate', 50)
            ->assertJsonPath('data.status_breakdown.submitted', 1);

        $response = $this->postJson("/api/v1/employer/jobs/{$job->id}/duplicate")
            ->assertCreated()
            ->assertJsonPath('data.status', JobStatus::Draft->value)
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Pending->value)
            ->assertJsonPath('data.type', JobType::Career->value);
        $duplicateId = $response->json('data.id');
        $this->assertNotSame($job->id, $duplicateId);
        $this->assertDatabaseHas('career_job_details', ['job_id' => $duplicateId]);
        $this->assertDatabaseHas('job_skill', [
            'job_id' => $duplicateId,
            'skill_id' => $job->skills()->firstOrFail()->id,
        ]);
    }

    public function test_admin_can_manage_safe_taxonomy_and_validated_platform_settings(): void
    {
        $admin = $this->user(RoleName::Admin);
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/skills')
            ->assertOk()
            ->assertJsonMissing(['slug' => 'observability']);

        $response = $this->postJson('/api/v1/admin/taxonomy/skills', [
            'name' => 'Observability',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'observability');
        $skillId = $response->json('data.id');
        $this->getJson('/api/v1/skills')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'observability']);
        $this->patchJson("/api/v1/admin/taxonomy/skills/{$skillId}", [
            'name' => 'Platform Observability',
            'slug' => 'platform-observability',
        ])->assertOk()
            ->assertJsonPath('data.slug', 'platform-observability');

        $this->patchJson('/api/v1/admin/settings/max_active_job_alerts', ['value' => 12])
            ->assertOk()
            ->assertJsonPath('data.value', 12);
        $this->assertSame(12, app(PlatformSettings::class)->integer('max_active_job_alerts'));
        $this->patchJson('/api/v1/admin/settings/max_active_job_alerts', ['value' => 1000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('value');

        $this->getJson('/api/v1/platform-settings')
            ->assertOk()
            ->assertJsonPath('data.support_email', 'support@delohub.si')
            ->assertJsonMissingPath('data.max_active_job_alerts');
        $this->getJson('/api/v1/admin/system')
            ->assertOk()
            ->assertJsonStructure(['data' => ['status', 'dependencies', 'queues', 'timestamp']]);
    }

    /** @return array{User, User, JobApplication} */
    private function application(): array
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $profile = $this->profile($candidate);
        $resume = $this->resume($profile);
        $job = $this->job($employer);
        $application = $profile->applications()->create([
            'job_id' => $job->id,
            'resume_id' => $resume->id,
            'status' => ApplicationStatus::Submitted,
            'cover_message' => 'Testna prijava.',
            'submitted_at' => now(),
        ]);

        return [$employer, $candidate, $application];
    }

    /** @param array<string, mixed> $overrides */
    private function user(RoleName $roleName, array $overrides = []): User
    {
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id, ...$overrides]);
    }

    private function profile(User $candidate): CandidateProfile
    {
        return CandidateProfile::query()->create([
            'user_id' => $candidate->id,
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'profile_type' => CandidateProfileType::Career,
            'headline' => 'Kandidat za platformo',
        ]);
    }

    private function resume(CandidateProfile $profile): Resume
    {
        $path = $profile->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\nresume");

        return $profile->resumes()->create([
            'display_name' => 'Glavni CV',
            'original_filename' => 'cv.pdf',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => Storage::disk('local')->size($path),
            'sha256' => hash('sha256', 'resume'),
            'is_default' => true,
            'scan_status' => 'clean',
            'scanned_at' => now(),
        ]);
    }

    private function job(User $employer): Job
    {
        $company = Company::query()->create([
            'name' => 'Operations '.Str::random(6),
            'slug' => 'operations-'.Str::lower(Str::random(8)),
            'verification_status' => CompanyVerificationStatus::Verified,
            'verified_at' => now(),
        ]);
        $company->members()->attach($employer->id, ['role' => 'owner']);
        $job = Job::query()->create([
            'company_id' => $company->id,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'created_by' => $employer->id,
            'type' => JobType::Career,
            'status' => JobStatus::Published,
            'moderation_status' => JobModerationStatus::Approved,
            'workplace' => Workplace::Hybrid,
            'slug' => 'operations-job-'.Str::lower(Str::random(8)),
            'title' => 'Platform Engineer',
            'description' => 'Dovolj dolg opis delovnega mesta za preverjanje operativnih funkcij platforme.',
            'featured' => false,
            'published_at' => now()->subHour(),
            'publicly_available_at' => now()->subHour(),
            'expires_at' => today()->addMonth(),
        ]);
        $job->careerDetails()->create([
            'salary_min' => 3000,
            'salary_max' => 4500,
            'salary_basis' => 'monthly',
            'employment_type' => 'full_time',
            'contract_type' => 'permanent',
            'seniority_level' => 'mid',
            'application_deadline' => today()->addWeeks(3),
        ]);
        $job->skills()->attach(Skill::query()->firstOrFail());

        return $job;
    }
}
