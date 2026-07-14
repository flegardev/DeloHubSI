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
use App\Models\Location;
use App\Models\Resume;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CandidatePrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
        Storage::fake('local');
    }

    public function test_candidate_can_export_portable_data_without_private_storage_metadata(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        $profile = $this->profile($candidate);
        $resume = $this->resume($profile);
        $candidate->policyAcceptances()->create([
            'policy' => 'privacy',
            'version' => config('privacy.privacy_version'),
            'accepted_at' => now(),
        ]);
        Sanctum::actingAs($candidate);

        $response = $this->getJson('/api/v1/candidate/privacy/export')
            ->assertOk()
            ->assertHeader('cache-control', 'no-store, private')
            ->assertHeader('content-disposition', 'attachment; filename="delohub-data-export.json"')
            ->assertJsonPath('data.account.email', $candidate->email)
            ->assertJsonPath('data.candidate_profile.headline', 'Zasebni kandidat')
            ->assertJsonPath('data.resumes.0.display_name', $resume->display_name)
            ->assertJsonPath('data.policy_acceptances.0.policy', 'privacy')
            ->assertJsonMissingPath('data.account.password')
            ->assertJsonMissingPath('data.resumes.0.path')
            ->assertJsonMissingPath('data.resumes.0.disk')
            ->assertJsonMissingPath('data.resumes.0.sha256');

        $this->assertNotEmpty($response->headers->get('X-Privacy-Request'));
        $this->assertDatabaseHas('privacy_requests', [
            'user_id' => $candidate->id,
            'type' => 'export',
            'status' => 'completed',
            'outcome_code' => 'json_delivered',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $candidate->id,
            'action' => 'privacy.data_exported',
        ]);
    }

    public function test_candidate_can_restrict_processing_keep_read_access_and_resume_processing(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        $this->profile($candidate);
        Sanctum::actingAs($candidate);

        $this->postJson('/api/v1/candidate/privacy/restriction', ['password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.request.type', 'restriction')
            ->assertJsonPath('data.request.outcome_code', 'processing_restricted');

        Sanctum::actingAs($candidate->fresh());
        $this->putJson('/api/v1/candidate/profile', [])
            ->assertStatus(423)
            ->assertJsonPath('code', 'processing_restricted');
        $this->getJson('/api/v1/candidate/profile')->assertOk();
        $this->getJson('/api/v1/candidate/privacy/export')->assertOk();

        $this->deleteJson('/api/v1/candidate/privacy/restriction', ['password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.processing_restricted_at', null)
            ->assertJsonPath('data.request.outcome_code', 'processing_resumed');

        Sanctum::actingAs($candidate->fresh());
        $this->putJson('/api/v1/candidate/profile', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_type');
        $this->assertNull($candidate->fresh()?->processing_restricted_at);
    }

    public function test_account_erasure_anonymizes_pii_and_preserves_application_history(): void
    {
        $candidate = $this->user(RoleName::Candidate, [
            'name' => 'Izbris Kandidat',
            'email' => 'izbris@example.test',
        ]);
        $employer = $this->user(RoleName::Employer);
        $profile = $this->profile($candidate);
        $resume = $this->resume($profile);
        $job = $this->job($employer);
        $application = $profile->applications()->create([
            'job_id' => $job->id,
            'resume_id' => $resume->id,
            'status' => ApplicationStatus::Submitted,
            'cover_message' => 'Zasebno spremno besedilo.',
            'submitted_at' => now(),
        ]);
        $history = $application->statusHistory()->create([
            'changed_by' => $candidate->id,
            'from_status' => null,
            'to_status' => ApplicationStatus::Submitted,
            'note' => 'Zasebna opomba kandidata.',
        ]);
        $note = $application->notes()->create([
            'author_id' => $employer->id,
            'body' => 'Interna opomba z osebnimi podatki.',
        ]);
        $message = $application->messages()->create([
            'sender_id' => $candidate->id,
            'body' => 'Zasebno sporočilo kandidata.',
        ]);
        $report = $candidate->submittedReports()->create([
            'reference' => (string) Str::uuid(),
            'target_type' => 'job',
            'target_id' => $job->id,
            'category' => 'privacy',
            'details' => 'Prijava z osebnimi podatki kandidata, ki se morajo izbrisati.',
            'status' => 'open',
            'active_key' => "{$candidate->id}:job:{$job->id}:privacy",
        ]);
        $candidate->savedJobs()->create(['job_id' => $job->id]);
        $candidate->createToken('erasure-test');
        $originalPath = $resume->path;
        Sanctum::actingAs($candidate);

        $this->deleteJson('/api/v1/candidate/privacy/account', [
            'password' => 'password',
            'confirmation' => 'DELETE',
            'acknowledge_retained_history' => true,
        ])->assertNoContent();

        $anonymized = $candidate->fresh();
        $this->assertNotNull($anonymized);
        $this->assertSame('Deleted candidate', $anonymized->name);
        $this->assertStringEndsWith('@privacy.invalid', $anonymized->email);
        $this->assertNotNull($anonymized->anonymized_at);
        $this->assertNotNull($anonymized->processing_restricted_at);
        $this->assertNull($anonymized->email_verified_at);

        Storage::disk('local')->assertMissing($originalPath);
        $erasedResume = Resume::withTrashed()->findOrFail($resume->id);
        $this->assertNotNull($erasedResume->erased_at);
        $this->assertSame('Erased resume', $erasedResume->display_name);
        $this->assertSame(0, $erasedResume->size_bytes);

        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'candidate_profile_id' => $profile->id,
            'cover_message' => null,
        ]);
        $this->assertDatabaseHas('application_status_history', [
            'id' => $history->id,
            'application_id' => $application->id,
            'note' => null,
        ]);
        $this->assertDatabaseHas('application_notes', [
            'id' => $note->id,
            'application_id' => $application->id,
            'body' => '[redacted after account erasure]',
        ]);
        $this->assertDatabaseHas('application_messages', [
            'id' => $message->id,
            'body' => '[redacted after account erasure]',
        ]);
        $this->assertDatabaseHas('reports', [
            'id' => $report->id,
            'details' => '[redacted after account erasure]',
        ]);
        $this->assertDatabaseHas('privacy_requests', [
            'user_id' => $candidate->id,
            'type' => 'erasure',
            'status' => 'completed',
            'active_key' => null,
            'outcome_code' => 'account_anonymized',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $candidate->id,
            'action' => 'privacy.account_erased',
        ]);
        $this->assertDatabaseMissing('saved_jobs', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $candidate->id]);
    }

    public function test_privacy_actions_require_current_password_and_explicit_erasure_acknowledgement(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        Sanctum::actingAs($candidate);

        $this->postJson('/api/v1/candidate/privacy/restriction', ['password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->deleteJson('/api/v1/candidate/privacy/account', [
            'password' => 'password',
            'confirmation' => 'delete',
            'acknowledge_retained_history' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['confirmation', 'acknowledge_retained_history']);

        $this->assertNull($candidate->fresh()?->processing_restricted_at);
        $this->assertDatabaseCount('privacy_requests', 0);
    }

    /** @param array<string, mixed> $overrides */
    private function user(RoleName $roleName, array $overrides = []): User
    {
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
            ...$overrides,
        ]);
    }

    private function profile(User $candidate): CandidateProfile
    {
        $profile = CandidateProfile::query()->create([
            'user_id' => $candidate->id,
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'profile_type' => CandidateProfileType::Student,
            'headline' => 'Zasebni kandidat',
            'bio' => 'Osebni opis kandidata.',
            'phone' => '+386 40 123 456',
        ]);
        $profile->studentProfile()->create([
            'school_name' => 'Univerza v Ljubljani',
            'study_program' => 'Računalništvo',
            'student_status_valid_until' => today()->addYear(),
        ]);

        return $profile;
    }

    private function resume(CandidateProfile $profile): Resume
    {
        $path = $profile->id.'/'.Str::uuid()->toString().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\nprivate resume bytes");

        return $profile->resumes()->create([
            'display_name' => 'Življenjepis kandidata',
            'original_filename' => 'osebni-cv.pdf',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => Storage::disk('local')->size($path),
            'sha256' => hash('sha256', 'private resume bytes'),
            'is_default' => true,
            'scan_status' => 'clean',
            'scanned_at' => now(),
        ]);
    }

    private function job(User $employer): Job
    {
        $company = Company::query()->create([
            'name' => 'Zasebnost d.o.o.',
            'slug' => 'zasebnost-'.Str::lower(Str::random(8)),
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
            'slug' => 'privacy-job-'.Str::lower(Str::random(8)),
            'title' => 'Razvijalec za zasebnost',
            'description' => 'Dovolj dolg opis delovnega mesta za preizkus zasebnostnega postopka.',
            'featured' => false,
            'published_at' => now()->subHour(),
            'publicly_available_at' => now()->subHour(),
            'expires_at' => today()->addMonth(),
        ]);
        $job->careerDetails()->create([
            'salary_min' => 2500,
            'salary_max' => 3500,
            'salary_basis' => 'monthly',
            'employment_type' => 'full_time',
            'contract_type' => 'permanent',
            'seniority_level' => 'mid',
            'application_deadline' => today()->addWeeks(3),
        ]);

        return $job;
    }
}
