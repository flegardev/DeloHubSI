<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResumeAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
        Storage::fake('local');
    }

    public function test_unsigned_direct_resume_download_is_rejected_by_signed_middleware(): void
    {
        $candidate = $this->createCandidateUser();
        $resume = $this->createAvailableResume($candidate);

        // Attempt direct access without signature
        $response = $this->get('/api/v1/resumes/' . $resume->id . '/download');
        $response->assertStatus(403);
    }

    public function test_tampered_signed_url_is_rejected(): void
    {
        $candidate = $this->createCandidateUser();
        $resume = $this->createAvailableResume($candidate);

        $validSignedUrl = URL::temporarySignedRoute(
            'resumes.download',
            now()->addMinutes(30),
            ['resume' => $resume->id],
        );

        // Tamper with signature query parameter
        $tamperedUrl = $validSignedUrl . 'tampered';
        $response = $this->get($tamperedUrl);
        $response->assertStatus(403);
    }

    public function test_valid_signed_url_allows_download_of_available_resume(): void
    {
        $candidate = $this->createCandidateUser();
        $resume = $this->createAvailableResume($candidate);

        $validSignedUrl = URL::temporarySignedRoute(
            'resumes.download',
            now()->addMinutes(30),
            ['resume' => $resume->id],
        );

        $response = $this->get($validSignedUrl);
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_candidate_cannot_delete_another_candidates_resume(): void
    {
        $candidateA = $this->createCandidateUser();
        $candidateB = $this->createCandidateUser();
        $resumeB = $this->createAvailableResume($candidateB);

        Sanctum::actingAs($candidateA);

        $response = $this->deleteJson('/api/v1/candidate/resumes/' . $resumeB->id);
        $response->assertStatus(403);
    }

    private function createCandidateUser(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'role_id' => \App\Models\Role::query()->where('name', RoleName::Candidate->value)->value('id'),
        ]);
    }

    private function createAvailableResume(User $user): Resume
    {
        $profile = CandidateProfile::firstOrCreate(
            ['user_id' => $user->id],
            ['profile_type' => \App\Enums\CandidateProfileType::Career->value]
        );
        $path = 'resumes/' . $user->id . '/test_resume.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 mock resume content');

        return $profile->resumes()->create([
            'disk' => 'local',
            'path' => $path,
            'original_filename' => 'test_resume.pdf',
            'display_name' => 'Moj Življenjepis',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'sha256' => hash('sha256', '%PDF-1.4 mock resume content'),
            'scan_status' => \App\Enums\ResumeScanStatus::Clean,
            'scanned_at' => now(),
        ]);
    }
}
