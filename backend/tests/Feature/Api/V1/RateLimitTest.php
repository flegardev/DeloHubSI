<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_public_job_search_is_limited_per_ip(): void
    {
        for ($attempt = 1; $attempt <= 60; $attempt++) {
            $this->withHeader('X-Forwarded-For', '203.0.113.10')
                ->getJson('/api/v1/jobs')
                ->assertOk();
        }

        $this->withHeader('X-Forwarded-For', '203.0.113.10')
            ->getJson('/api/v1/jobs')
            ->assertStatus(429)
            ->assertHeader('retry-after');

        $this->withHeader('X-Forwarded-For', '203.0.113.11')
            ->getJson('/api/v1/jobs')
            ->assertOk();
    }

    public function test_resume_upload_is_limited_per_authenticated_user(): void
    {
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $candidate = User::factory()->create(['role_id' => $role->id]);
        Sanctum::actingAs($candidate);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/candidate/resumes')->assertUnprocessable();
        }

        $this->postJson('/api/v1/candidate/resumes')
            ->assertStatus(429)
            ->assertHeader('retry-after');
    }

    public function test_password_reset_requests_are_limited_per_ip(): void
    {
        Notification::fake();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/forgot-password', [
                'email' => 'missing@example.si',
            ])->assertAccepted();
        }

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'missing@example.si',
        ])->assertStatus(429)->assertHeader('retry-after');
    }
}
