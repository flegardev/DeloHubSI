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
use App\Events\ResumeUploaded;
use App\Jobs\ScanResume;
use App\Models\CandidateProfile;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Location;
use App\Models\Resume;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApplicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
        Storage::fake('local');
    }

    public function test_candidate_can_create_and_update_a_typed_profile_with_nullable_fields(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        $location = Location::query()->where('slug', 'ljubljana')->firstOrFail();
        Sanctum::actingAs($candidate);

        $this->getJson('/api/v1/candidate/profile')
            ->assertOk()
            ->assertExactJson(['data' => null]);

        $this->putJson('/api/v1/candidate/profile', [
            'profile_type' => CandidateProfileType::Both->value,
            'student_profile' => [
                'school_name' => 'Univerza v Ljubljani',
            ],
            'career_profile' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'student_profile.study_program',
                'career_profile',
            ]);

        $this->putJson('/api/v1/candidate/profile', [
            'location_id' => $location->id,
            'profile_type' => CandidateProfileType::Both->value,
            'headline' => null,
            'bio' => null,
            'phone' => null,
            'student_profile' => [
                'school_name' => 'Univerza v Ljubljani',
                'study_program' => 'Računalništvo',
                'student_status_valid_until' => null,
            ],
            'career_profile' => [
                'current_title' => 'Junior razvijalec',
                'years_experience' => null,
                'education_level' => null,
                'desired_workplace' => null,
            ],
        ])->assertOk()
            ->assertJsonPath('data.location_id', $location->id)
            ->assertJsonPath('data.location.slug', 'ljubljana')
            ->assertJsonPath('data.profile_type', CandidateProfileType::Both->value)
            ->assertJsonPath('data.headline', null)
            ->assertJsonPath('data.student_profile.study_program', 'Računalništvo')
            ->assertJsonPath('data.career_profile.years_experience', null);

        $this->assertDatabaseHas('candidate_profiles', [
            'user_id' => $candidate->id,
            'location_id' => $location->id,
            'headline' => null,
        ]);
        $this->assertDatabaseCount('student_profiles', 1);
        $this->assertDatabaseCount('career_profiles', 1);
    }

    public function test_resume_upload_validates_files_stays_private_and_dispatches_integration_event(): void
    {
        Event::fake([ResumeUploaded::class]);
        Queue::fake([ScanResume::class]);
        $candidate = $this->user(RoleName::Candidate);
        $this->profile($candidate);
        Sanctum::actingAs($candidate);

        $this->post('/api/v1/candidate/resumes', [
            'file' => UploadedFile::fake()->create('payload.pdf', 100, 'text/plain'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->post('/api/v1/candidate/resumes', [
            'file' => UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $response = $this->post('/api/v1/candidate/resumes', [
            'file' => UploadedFile::fake()->create('Moj življenjepis.pdf', 100, 'application/pdf'),
            'display_name' => 'Glavni življenjepis',
            'is_default' => true,
        ], ['Accept' => 'application/json']);

        $response
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'Glavni življenjepis')
            ->assertJsonPath('data.original_filename', 'Moj življenjepis.pdf')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.is_default', true)
            ->assertJsonPath('data.scan_status', 'pending')
            ->assertJsonMissingPath('data.disk')
            ->assertJsonMissingPath('data.path')
            ->assertJsonMissingPath('data.sha256');

        $resume = Resume::query()->firstOrFail();
        Storage::disk('local')->assertExists($resume->path);
        $this->assertStringNotContainsString('Moj življenjepis', $resume->path);
        $this->assertStringStartsWith('.quarantine/resumes/', $resume->path);
        $this->assertSame(64, strlen($resume->sha256));
        Event::assertDispatched(ResumeUploaded::class, fn (ResumeUploaded $event): bool => $event->resume->is($resume));
        Queue::assertPushed(ScanResume::class, fn (ScanResume $job): bool => $job->resumeId === $resume->id);
    }

    public function test_signed_resume_download_is_authorized_temporary_and_tamper_resistant(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        $resume = $this->resume($this->profile($candidate));

        $this->postJson('/api/v1/candidate/resumes/'.$resume->id.'/download-url')
            ->assertUnauthorized();

        Sanctum::actingAs($candidate);
        $url = $this->postJson('/api/v1/candidate/resumes/'.$resume->id.'/download-url')
            ->assertOk()
            ->assertJsonStructure(['data' => ['url', 'expires_at']])
            ->json('data.url');

        $this->get($url)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff');

        $tampered = preg_replace('/signature=./', 'signature=x', $url);
        $this->get((string) $tampered)->assertForbidden();

        Sanctum::actingAs($this->user(RoleName::Admin));
        $this->postJson('/api/v1/candidate/resumes/'.$resume->id.'/download-url')->assertForbidden();

        $expiredUrl = URL::temporarySignedRoute(
            'resumes.download',
            now()->subMinute(),
            ['resume' => $resume],
        );
        $this->get($expiredUrl)->assertForbidden();
    }

    public function test_resume_ownership_is_isolated_and_unused_resume_can_be_deleted(): void
    {
        $owner = $this->user(RoleName::Candidate);
        $intruder = $this->user(RoleName::Candidate);
        $resume = $this->resume($this->profile($owner));
        $this->profile($intruder);

        Sanctum::actingAs($intruder);
        $this->getJson('/api/v1/candidate/resumes')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/candidate/resumes/'.$resume->id.'/download-url')->assertForbidden();
        $this->deleteJson('/api/v1/candidate/resumes/'.$resume->id)->assertForbidden();

        Sanctum::actingAs($owner);
        $this->deleteJson('/api/v1/candidate/resumes/'.$resume->id)->assertNoContent();
        $this->assertSoftDeleted('resumes', ['id' => $resume->id]);
        Storage::disk('local')->assertMissing($resume->path);
    }

    public function test_database_enforces_one_active_default_resume_per_candidate(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        $profile = $this->profile($candidate);
        $first = $this->resume($profile);

        try {
            $this->resume($profile);
            $this->fail('A second active default resume should violate the partial unique index.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $first->delete();
        $replacement = $this->resume($profile);

        $this->assertTrue($replacement->is_default);
        $this->assertSame(1, $profile->resumes()->where('is_default', true)->count());
    }

    public function test_candidate_can_apply_once_only_to_an_active_public_job_with_owned_resume(): void
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $profile = $this->profile($candidate);
        $resume = $this->resume($profile);
        $job = $this->job($employer, JobStatus::Published);
        Sanctum::actingAs($candidate);

        $response = $this->postJson('/api/v1/jobs/'.$job->slug.'/applications', [
            'resume_id' => $resume->id,
            'cover_message' => 'Z veseljem bi se pridružil vaši razvojni ekipi.',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.status', ApplicationStatus::Submitted->value)
            ->assertJsonPath('data.job.id', $job->id)
            ->assertJsonPath('data.resume.id', $resume->id)
            ->assertJsonPath('data.history.0.to_status', ApplicationStatus::Submitted->value)
            ->assertJsonMissingPath('data.history.0.note')
            ->assertJsonMissingPath('data.history.0.changed_by');

        $applicationId = $response->json('data.id');
        $this->assertDatabaseHas('application_status_history', [
            'application_id' => $applicationId,
            'changed_by' => $candidate->id,
            'from_status' => null,
            'to_status' => ApplicationStatus::Submitted->value,
        ]);

        $this->postJson('/api/v1/jobs/'.$job->slug.'/applications', ['resume_id' => $resume->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('job');
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseCount('application_status_history', 1);

        $this->getJson('/api/v1/candidate/applications?job_id='.$job->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $applicationId);

        $otherCandidate = $this->user(RoleName::Candidate);
        $otherResume = $this->resume($this->profile($otherCandidate));
        $otherJob = $this->job($employer, JobStatus::Published);
        $this->postJson('/api/v1/jobs/'.$otherJob->slug.'/applications', ['resume_id' => $otherResume->id])
            ->assertNotFound();
    }

    public function test_candidate_cannot_apply_to_inactive_expired_or_future_jobs(): void
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $resume = $this->resume($this->profile($candidate));
        Sanctum::actingAs($candidate);

        $draft = $this->job($employer, JobStatus::Draft);
        $expired = $this->job($employer, JobStatus::Published, [
            'expires_at' => today()->subDay(),
        ]);
        $future = $this->job($employer, JobStatus::Published, [
            'published_at' => now()->addHour(),
        ]);

        foreach ([$draft, $expired, $future] as $job) {
            $this->postJson('/api/v1/jobs/'.$job->slug.'/applications', ['resume_id' => $resume->id])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('job');
        }

        $this->assertDatabaseCount('applications', 0);
    }

    public function test_employer_status_pipeline_and_candidate_withdrawal_preserve_history(): void
    {
        [$employer, $candidate, $application] = $this->submittedApplication();
        Sanctum::actingAs($employer);

        $this->patchJson('/api/v1/employer/applications/'.$application->id.'/status', [
            'status' => ApplicationStatus::Offer->value,
        ])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertDatabaseCount('application_status_history', 1);

        foreach ([
            ApplicationStatus::Reviewing,
            ApplicationStatus::Shortlisted,
            ApplicationStatus::Interview,
        ] as $status) {
            $this->patchJson('/api/v1/employer/applications/'.$application->id.'/status', [
                'status' => $status->value,
                'note' => 'Interna opomba za korak '.$status->value,
            ])->assertOk()->assertJsonPath('data.status', $status->value);
        }

        Sanctum::actingAs($candidate);
        $response = $this->postJson('/api/v1/candidate/applications/'.$application->id.'/withdraw', [
            'note' => 'Sprejel sem drugo ponudbo.',
        ]);
        $response
            ->assertOk()
            ->assertJsonPath('data.status', ApplicationStatus::Withdrawn->value)
            ->assertJsonMissingPath('data.history.1.note')
            ->assertJsonMissingPath('data.history.1.changed_by');
        $this->assertNotNull($response->json('data.withdrawn_at'));
        $this->assertDatabaseCount('application_status_history', 5);
        $this->assertDatabaseHas('application_status_history', [
            'application_id' => $application->id,
            'from_status' => ApplicationStatus::Interview->value,
            'to_status' => ApplicationStatus::Withdrawn->value,
            'note' => 'Sprejel sem drugo ponudbo.',
        ]);

        $this->postJson('/api/v1/candidate/applications/'.$application->id.'/withdraw')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_employer_can_complete_pipeline_and_terminal_status_cannot_change(): void
    {
        [$employer, , $application] = $this->submittedApplication();
        Sanctum::actingAs($employer);

        foreach ([
            ApplicationStatus::Reviewing,
            ApplicationStatus::Shortlisted,
            ApplicationStatus::Interview,
            ApplicationStatus::Offer,
            ApplicationStatus::Hired,
        ] as $status) {
            $this->patchJson('/api/v1/employer/applications/'.$application->id.'/status', [
                'status' => $status->value,
            ])->assertOk()->assertJsonPath('data.status', $status->value);
        }

        $this->patchJson('/api/v1/employer/applications/'.$application->id.'/status', [
            'status' => ApplicationStatus::Rejected->value,
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertDatabaseCount('application_status_history', 6);
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => ApplicationStatus::Hired->value,
        ]);
    }

    public function test_employer_notes_and_resume_access_are_owned_and_never_leak_to_candidate(): void
    {
        [$employer, $candidate, $application] = $this->submittedApplication();
        $intruder = $this->user(RoleName::Employer);
        $this->company($intruder);
        Sanctum::actingAs($employer);

        $this->postJson('/api/v1/employer/applications/'.$application->id.'/notes', [
            'body' => 'Pokličemo kandidata v ponedeljek.',
        ])->assertCreated()
            ->assertJsonPath('data.author.id', $employer->id);

        $detail = $this->getJson('/api/v1/employer/applications/'.$application->id);
        $detail
            ->assertOk()
            ->assertJsonPath('data.candidate.email', $candidate->email)
            ->assertJsonPath('data.notes.0.body', 'Pokličemo kandidata v ponedeljek.')
            ->assertJsonStructure(['data' => ['resume' => ['id', 'download_url', 'expires_at']]])
            ->assertJsonMissingPath('data.resume.disk')
            ->assertJsonMissingPath('data.resume.path')
            ->assertJsonMissingPath('data.resume.sha256');

        $this->postJson('/api/v1/candidate/resumes/'.$application->resume_id.'/download-url')->assertOk();

        Sanctum::actingAs($intruder);
        $this->getJson('/api/v1/employer/jobs/'.$application->job_id.'/applications')->assertForbidden();
        $this->getJson('/api/v1/employer/applications/'.$application->id)->assertForbidden();
        $this->patchJson('/api/v1/employer/applications/'.$application->id.'/status', [
            'status' => ApplicationStatus::Reviewing->value,
        ])->assertForbidden();
        $this->getJson('/api/v1/employer/applications/'.$application->id.'/notes')->assertForbidden();
        $this->postJson('/api/v1/candidate/resumes/'.$application->resume_id.'/download-url')->assertForbidden();

        $otherCandidate = $this->user(RoleName::Candidate);
        $this->profile($otherCandidate);
        Sanctum::actingAs($otherCandidate);
        $this->getJson('/api/v1/candidate/applications/'.$application->id)->assertForbidden();
        $this->postJson('/api/v1/candidate/applications/'.$application->id.'/withdraw')->assertForbidden();

        Sanctum::actingAs($candidate);
        $candidateDetail = $this->getJson('/api/v1/candidate/applications/'.$application->id);
        $candidateDetail
            ->assertOk()
            ->assertJsonMissingPath('data.notes')
            ->assertJsonMissing(['body' => 'Pokličemo kandidata v ponedeljek.'])
            ->assertJsonMissingPath('data.history.0.note')
            ->assertJsonMissingPath('data.history.0.changed_by');
    }

    public function test_application_blocks_resume_and_job_deletion_and_counts_are_exposed(): void
    {
        [$employer, $candidate, $application] = $this->submittedApplication();

        Sanctum::actingAs($candidate);
        $this->deleteJson('/api/v1/candidate/resumes/'.$application->resume_id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('resume');

        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/jobs')
            ->assertOk()
            ->assertJsonPath('data.0.applications_count', 1);
        $this->deleteJson('/api/v1/employer/jobs/'.$application->job_id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('job');

        $this->assertDatabaseHas('applications', ['id' => $application->id]);
        $this->assertDatabaseHas('application_status_history', [
            'application_id' => $application->id,
            'to_status' => ApplicationStatus::Submitted->value,
        ]);
        $this->assertDatabaseHas('jobs', [
            'id' => $application->job_id,
            'deleted_at' => null,
        ]);
    }

    private function user(RoleName $roleName): User
    {
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function profile(User $candidate): CandidateProfile
    {
        $profile = CandidateProfile::query()->create([
            'user_id' => $candidate->id,
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'profile_type' => CandidateProfileType::Student,
            'headline' => 'Testni kandidat',
            'bio' => 'Profil kandidata za preverjanje prijavnega procesa.',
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
        Storage::disk('local')->put($path, "%PDF-1.4\nprivate resume");

        return $profile->resumes()->create([
            'display_name' => 'Testni življenjepis',
            'original_filename' => 'cv.pdf',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => Storage::disk('local')->size($path),
            'sha256' => hash('sha256', 'private resume'),
            'is_default' => true,
            'scan_status' => 'clean',
            'scanned_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function job(User $employer, JobStatus $status, array $overrides = []): Job
    {
        $company = $this->company($employer);
        $job = Job::query()->create([
            'company_id' => $company->id,
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'created_by' => $employer->id,
            'type' => JobType::Career,
            'status' => $status,
            'moderation_status' => $status === JobStatus::Published
                ? JobModerationStatus::Approved
                : JobModerationStatus::Pending,
            'workplace' => Workplace::Hybrid,
            'slug' => 'application-job-'.Str::lower(Str::random(10)),
            'title' => 'Razvijalec za test prijave',
            'description' => 'Dovolj dolg opis delovnega mesta, namenjen preverjanju celotnega procesa prijave.',
            'featured' => false,
            'published_at' => $status === JobStatus::Published ? now()->subHour() : null,
            'publicly_available_at' => $status === JobStatus::Published ? now()->subHour() : null,
            'expires_at' => today()->addMonth(),
            ...$overrides,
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

    private function company(User $owner): Company
    {
        $company = Company::query()->create([
            'name' => 'Podjetje '.Str::random(8),
            'slug' => 'company-'.Str::lower(Str::random(10)),
            'verification_status' => CompanyVerificationStatus::Verified,
            'verified_at' => now(),
        ]);
        $company->members()->attach($owner->id, ['role' => 'owner']);

        return $company;
    }

    /** @return array{User, User, JobApplication} */
    private function submittedApplication(): array
    {
        $employer = $this->user(RoleName::Employer);
        $candidate = $this->user(RoleName::Candidate);
        $profile = $this->profile($candidate);
        $resume = $this->resume($profile);
        $job = $this->job($employer, JobStatus::Published);

        $application = $profile->applications()->create([
            'job_id' => $job->id,
            'resume_id' => $resume->id,
            'status' => ApplicationStatus::Submitted,
            'cover_message' => 'Testno spremno sporočilo.',
            'submitted_at' => now(),
        ]);
        $application->statusHistory()->create([
            'changed_by' => $candidate->id,
            'from_status' => null,
            'to_status' => ApplicationStatus::Submitted,
        ]);

        return [$employer, $candidate, $application];
    }
}
