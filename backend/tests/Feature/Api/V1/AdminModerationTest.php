<?php

namespace Tests\Feature\Api\V1;

use App\Enums\CandidateProfileType;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobType;
use App\Enums\RoleName;
use App\Enums\Workplace;
use App\Models\CandidateProfile;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\Location;
use App\Models\Resume;
use App\Models\Role;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
    }

    public function test_admin_routes_are_isolated_and_overview_reports_real_queues(): void
    {
        $admin = $this->user(RoleName::Admin);
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $company = $this->company($employer, CompanyVerificationStatus::Pending, 'SI-QUEUE-1');
        $this->submittedJob($company, $employer);

        $this->get('/api/v1/admin/overview')->assertUnauthorized();

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/admin/overview')->assertForbidden();

        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/admin/companies')->assertForbidden();
        $this->getJson('/api/v1/admin/jobs')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.pending_companies', 1)
            ->assertJsonPath('data.pending_jobs', 1)
            ->assertJsonPath('data.verified_companies', 0)
            ->assertJsonPath('data.approved_jobs', 0)
            ->assertJsonPath('data.total_users', 3);
        $this->getJson('/api/v1/admin/companies?status=pending&search=QUEUE')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $company->id);
        $this->getJson('/api/v1/admin/jobs?status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_company_rejection_is_visible_and_owner_can_resubmit_before_approval(): void
    {
        $admin = $this->user(RoleName::Admin);
        $owner = $this->user(RoleName::Employer);
        $intruder = $this->user(RoleName::Employer);
        $company = $this->company($owner, CompanyVerificationStatus::Pending, 'SI-REVIEW-1');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/companies/'.$company->id.'/reject', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
        $this->postJson('/api/v1/admin/companies/'.$company->id.'/reject', [
            'reason' => 'Matična številka se ne ujema z oddanimi podatki.',
        ])->assertOk()
            ->assertJsonPath('data.verification_status', CompanyVerificationStatus::Rejected->value)
            ->assertJsonPath(
                'data.latest_verification.review_note',
                'Matična številka se ne ujema z oddanimi podatki.',
            );

        Sanctum::actingAs($intruder);
        $this->postJson('/api/v1/employer/companies/'.$company->id.'/submit-verification', [
            'registration_number' => 'SI-REVIEW-2',
        ])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/employer/companies')
            ->assertOk()
            ->assertJsonPath('data.0.latest_verification.status', 'rejected')
            ->assertJsonPath(
                'data.0.latest_verification.review_note',
                'Matična številka se ne ujema z oddanimi podatki.',
            );
        $this->postJson('/api/v1/employer/companies/'.$company->id.'/submit-verification', [
            'registration_number' => 'SI-REVIEW-2',
            'submission_note' => 'Podatke smo preverili in popravili.',
        ])->assertOk()
            ->assertJsonPath('data.verification_status', CompanyVerificationStatus::Pending->value)
            ->assertJsonPath('data.registration_number', 'SI-REVIEW-2')
            ->assertJsonPath(
                'data.latest_verification.submission_note',
                'Podatke smo preverili in popravili.',
            );
        $this->postJson('/api/v1/employer/companies/'.$company->id.'/submit-verification', [
            'registration_number' => 'SI-REVIEW-2',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/companies/'.$company->id.'/approve', [
            'note' => 'Registrski podatki so potrjeni.',
        ])->assertOk()
            ->assertJsonPath('data.verification_status', CompanyVerificationStatus::Verified->value)
            ->assertJsonPath('data.latest_verification.status', 'verified')
            ->assertJsonPath('data.latest_verification.reviewer.id', $admin->id);
        $this->postJson('/api/v1/admin/companies/'.$company->id.'/approve')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseCount('company_verifications', 2);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'company.verification.rejected',
            'auditable_id' => $company->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $owner->id,
            'action' => 'company.verification.resubmitted',
            'auditable_id' => $company->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'company.verification.approved',
            'auditable_id' => $company->id,
        ]);

        $missingRegistration = $this->company(
            $owner,
            CompanyVerificationStatus::Pending,
            null,
            'Podjetje brez matične',
        );
        $this->postJson('/api/v1/admin/companies/'.$missingRegistration->id.'/approve')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('registration_number');
    }

    public function test_job_moderation_controls_publication_application_edits_and_resubmission(): void
    {
        $admin = $this->user(RoleName::Admin);
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $company = $this->company($employer, CompanyVerificationStatus::Verified, 'SI-JOB-1');

        Sanctum::actingAs($employer);
        $created = $this->postJson('/api/v1/employer/jobs', $this->careerPayload($company))
            ->assertCreated()
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Pending->value);
        $jobId = (int) $created->json('data.id');
        $slug = (string) $created->json('data.slug');

        $this->postJson('/api/v1/employer/jobs/'.$jobId.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Pending->value);
        $this->getJson('/api/v1/jobs/'.$slug)->assertNotFound();

        $resume = $this->resume($this->profile($candidate));
        Sanctum::actingAs($candidate);
        $this->postJson('/api/v1/jobs/'.$slug.'/applications', ['resume_id' => $resume->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('job');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/jobs/'.$jobId.'/approve', [
            'note' => 'Oglas je skladen s pravili objave.',
        ])->assertOk()
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Approved->value)
            ->assertJsonPath('data.moderator.id', $admin->id);
        $this->getJson('/api/v1/jobs/'.$slug)->assertOk();

        Sanctum::actingAs($employer);
        $this->patchJson('/api/v1/employer/jobs/'.$jobId, [])
            ->assertOk()
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Approved->value);
        $updatedPayload = $this->careerPayload($company);
        $updatedPayload['title'] = 'Posodobljen backend Laravel razvijalec';
        $this->patchJson('/api/v1/employer/jobs/'.$jobId, $updatedPayload)
            ->assertOk()
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Pending->value)
            ->assertJsonPath('data.moderation_note', null);
        $this->getJson('/api/v1/jobs/'.$slug)->assertNotFound();

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/jobs/'.$jobId.'/approve')->assertOk();
        $this->postJson('/api/v1/admin/jobs/'.$jobId.'/reject', [
            'reason' => 'Oglas po naknadnem pregledu vsebuje zavajajočo trditev.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'paused')
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Rejected->value)
            ->assertJsonPath(
                'data.moderation_note',
                'Oglas po naknadnem pregledu vsebuje zavajajočo trditev.',
            );
        $this->getJson('/api/v1/jobs/'.$slug)->assertNotFound();

        Sanctum::actingAs($employer);
        $this->postJson('/api/v1/employer/jobs/'.$jobId.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Pending->value)
            ->assertJsonPath('data.moderation_note', null);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'job.moderation.reset',
            'auditable_id' => $jobId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'job.moderation.rejected',
            'auditable_id' => $jobId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $employer->id,
            'action' => 'job.moderation.submitted',
            'auditable_id' => $jobId,
        ]);
    }

    public function test_audit_feed_is_admin_only_append_only_and_minimized(): void
    {
        $admin = $this->user(RoleName::Admin);
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer, CompanyVerificationStatus::Pending, 'SI-AUDIT-1');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/companies/'.$company->id.'/approve')->assertOk();

        $this->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.action', 'company.verification.approved')
            ->assertJsonPath('data.0.metadata.to', 'verified');
        $this->postJson('/api/v1/admin/audit-logs')->assertMethodNotAllowed();
        $this->deleteJson('/api/v1/admin/audit-logs')->assertMethodNotAllowed();

        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'company.verification.approved',
        ]);
    }

    public function test_admin_cannot_approve_a_job_that_bypassed_publishability_validation(): void
    {
        $admin = $this->user(RoleName::Admin);
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer, CompanyVerificationStatus::Verified, 'SI-JOB-GUARD');

        Sanctum::actingAs($employer);
        $jobId = $this->postJson('/api/v1/employer/jobs', $this->careerPayload($company))
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/v1/employer/jobs/'.$jobId.'/publish')->assertOk();

        Job::query()->whereKey($jobId)->update(['expires_at' => null]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/jobs/'.$jobId.'/approve')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expires_at');

        Job::query()->whereKey($jobId)->update(['expires_at' => today()->addMonth()]);
        Job::query()->findOrFail($jobId)->careerDetails()->update(['salary_min' => null]);
        $this->postJson('/api/v1/admin/jobs/'.$jobId.'/approve')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('career_details.salary_min');

        $this->assertDatabaseHas('jobs', [
            'id' => $jobId,
            'moderation_status' => JobModerationStatus::Pending->value,
        ]);
    }

    private function user(RoleName $roleName): User
    {
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function company(
        User $owner,
        CompanyVerificationStatus $status,
        ?string $registrationNumber,
        string $name = 'Moderirano podjetje',
    ): Company {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(8)),
            'registration_number' => $registrationNumber,
            'verification_status' => $status,
            'verified_at' => $status === CompanyVerificationStatus::Verified ? now() : null,
        ]);
        $company->members()->attach($owner->id, ['role' => 'owner']);
        $company->verifications()->create([
            'submitted_by' => $owner->id,
            'status' => $status,
            'submitted_at' => now()->subMinute(),
            'reviewed_at' => $status === CompanyVerificationStatus::Pending ? null : now(),
        ]);

        return $company;
    }

    private function submittedJob(Company $company, User $creator): Job
    {
        $job = Job::query()->create([
            'company_id' => $company->id,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'created_by' => $creator->id,
            'type' => JobType::Career,
            'status' => 'published',
            'moderation_status' => JobModerationStatus::Pending,
            'workplace' => Workplace::Hybrid,
            'slug' => 'moderation-job-'.Str::lower(Str::random(8)),
            'title' => 'Moderacijski testni oglas',
            'description' => 'Dovolj dolg opis oglasa za preverjanje administratorske moderacijske vrste.',
            'expires_at' => today()->addMonth(),
            'published_at' => now(),
        ]);
        $job->careerDetails()->create([
            'salary_basis' => 'monthly',
            'employment_type' => 'full_time',
            'contract_type' => 'permanent',
            'seniority_level' => 'mid',
        ]);

        return $job;
    }

    /** @return array<string, mixed> */
    private function careerPayload(Company $company): array
    {
        return [
            'company_id' => $company->id,
            'type' => JobType::Career->value,
            'title' => 'Backend Laravel razvijalec',
            'description' => 'Iščemo izkušenega razvijalca za dolgoročno delo na sodobnih spletnih produktih.',
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'workplace' => Workplace::Hybrid->value,
            'expires_at' => today()->addMonth()->toDateString(),
            'skill_ids' => [Skill::query()->where('slug', 'laravel')->value('id')],
            'career_details' => [
                'salary_min' => 2500,
                'salary_max' => 3500,
                'salary_basis' => 'monthly',
                'employment_type' => 'full_time',
                'contract_type' => 'permanent',
                'seniority_level' => 'mid',
                'experience_years' => 3,
            ],
        ];
    }

    private function profile(User $candidate): CandidateProfile
    {
        $profile = CandidateProfile::query()->create([
            'user_id' => $candidate->id,
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'profile_type' => CandidateProfileType::Career,
            'headline' => 'Kandidat za moderacijski test',
        ]);
        $profile->careerProfile()->create(['current_title' => 'PHP razvijalec']);

        return $profile;
    }

    private function resume(CandidateProfile $profile): Resume
    {
        return $profile->resumes()->create([
            'display_name' => 'Moderacijski CV',
            'original_filename' => 'cv.pdf',
            'disk' => 'local',
            'path' => $profile->id.'/'.Str::uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'sha256' => hash('sha256', 'moderation-test'),
            'is_default' => true,
            'scan_status' => 'clean',
            'scanned_at' => now(),
        ]);
    }
}
