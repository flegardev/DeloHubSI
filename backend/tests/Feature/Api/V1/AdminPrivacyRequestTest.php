<?php

namespace Tests\Feature\Api\V1;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Enums\RoleName;
use App\Models\PrivacyRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPrivacyRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_admin_can_filter_requests_with_minimized_candidate_identity_and_lifecycle_fields(): void
    {
        $admin = $this->user(RoleName::Admin);
        $candidate = $this->user(RoleName::Candidate, [
            'name' => 'Maja Zasebnost',
            'email' => 'maja.privacy@example.test',
        ]);
        $otherCandidate = $this->user(RoleName::Candidate);
        $requestedAt = now()->subDay()->startOfHour();
        $matching = $this->privacyRequest($candidate, [
            'type' => PrivacyRequestType::Export,
            'status' => PrivacyRequestStatus::Completed,
            'active_key' => 'candidate:private:active-key',
            'outcome_code' => 'json_delivered',
            'requested_at' => $requestedAt,
            'completed_at' => $requestedAt->copy()->addMinute(),
        ]);
        $this->privacyRequest($candidate, [
            'type' => PrivacyRequestType::Export,
            'status' => PrivacyRequestStatus::Pending,
            'requested_at' => now(),
        ]);
        $this->privacyRequest($otherCandidate, [
            'type' => PrivacyRequestType::Export,
            'status' => PrivacyRequestStatus::Completed,
            'requested_at' => now(),
        ]);
        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/admin/privacy-requests?'.http_build_query([
            'type' => PrivacyRequestType::Export->value,
            'status' => PrivacyRequestStatus::Completed->value,
            'candidate_id' => $candidate->id,
            'requested_from' => $requestedAt->copy()->subDay()->toDateString(),
            'requested_to' => $requestedAt->copy()->addDay()->toDateString(),
            'per_page' => 10,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reference', $matching->reference)
            ->assertJsonPath('data.0.type', PrivacyRequestType::Export->value)
            ->assertJsonPath('data.0.status', PrivacyRequestStatus::Completed->value)
            ->assertJsonPath('data.0.outcome_code', 'json_delivered')
            ->assertJsonPath('data.0.candidate.id', $candidate->id)
            ->assertJsonPath('data.0.candidate.name', 'Maja Zasebnost')
            ->assertJsonPath('data.0.candidate.email', 'maja.privacy@example.test')
            ->assertJsonPath('data.0.candidate.anonymized_at', null)
            ->assertJsonMissingPath('data.0.active_key')
            ->assertJsonMissingPath('data.0.candidate.password')
            ->assertJsonMissingPath('data.0.candidate.processing_restricted_at');

        $this->assertSame($requestedAt->toIso8601String(), $response->json('data.0.requested_at'));
        $this->postJson('/api/v1/admin/privacy-requests')->assertMethodNotAllowed();
        $this->patchJson('/api/v1/admin/privacy-requests')->assertMethodNotAllowed();
    }

    public function test_unauthenticated_and_non_admin_tenants_cannot_read_privacy_oversight(): void
    {
        $candidate = $this->user(RoleName::Candidate);
        $otherCandidate = $this->user(RoleName::Candidate);
        $employer = $this->user(RoleName::Employer);
        $this->privacyRequest($otherCandidate);
        $path = '/api/v1/admin/privacy-requests?candidate_id='.$otherCandidate->id;

        $this->getJson($path)->assertUnauthorized();

        Sanctum::actingAs($candidate);
        $this->getJson($path)->assertForbidden();

        Sanctum::actingAs($employer);
        $this->getJson($path)->assertForbidden();
    }

    public function test_admin_filters_and_pagination_parameters_are_strictly_validated(): void
    {
        Sanctum::actingAs($this->user(RoleName::Admin));

        $this->getJson('/api/v1/admin/privacy-requests?'.http_build_query([
            'type' => 'profiling',
            'status' => 'approved',
            'candidate_id' => 999999,
            'requested_from' => '14-07-2026',
            'requested_to' => 'yesterday',
            'page' => 0,
            'per_page' => 101,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'type',
                'status',
                'candidate_id',
                'requested_from',
                'requested_to',
                'page',
                'per_page',
            ]);

        $this->getJson('/api/v1/admin/privacy-requests?requested_from=2026-07-15&requested_to=2026-07-14')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['requested_from', 'requested_to']);
    }

    public function test_admin_privacy_requests_are_paginated_in_stable_latest_first_order(): void
    {
        $admin = $this->user(RoleName::Admin);
        $candidate = $this->user(RoleName::Candidate);
        $base = now()->subHour()->startOfMinute();
        $references = [];

        for ($index = 0; $index < 5; $index++) {
            $references[] = $this->privacyRequest($candidate, [
                'requested_at' => $base->copy()->addMinutes($index),
            ])->reference;
        }

        Sanctum::actingAs($admin);
        $response = $this->getJson('/api/v1/admin/privacy-requests?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('data.0.reference', $references[2])
            ->assertJsonPath('data.1.reference', $references[1]);

        $this->assertStringContainsString('per_page=2', (string) $response->json('links.next'));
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

    /** @param array<string, mixed> $overrides */
    private function privacyRequest(User $candidate, array $overrides = []): PrivacyRequest
    {
        return PrivacyRequest::query()->create([
            'reference' => Str::uuid()->toString(),
            'user_id' => $candidate->id,
            'type' => PrivacyRequestType::Restriction,
            'status' => PrivacyRequestStatus::Completed,
            'active_key' => null,
            'outcome_code' => 'processing_restricted',
            'requested_at' => Carbon::now(),
            'completed_at' => Carbon::now(),
            'cancelled_at' => null,
            ...$overrides,
        ]);
    }
}
