<?php

namespace Tests\Feature\Api\V1;

use App\Enums\CompanyVerificationStatus;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\Role;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        config()->set('invitations.frontend_url', 'https://app.example.test');
        config()->set('invitations.ttl_hours', 168);
    }

    public function test_verified_owner_creates_a_hashed_encrypted_queued_invitation_and_reads_the_team(): void
    {
        Notification::fake();
        $owner = $this->user(RoleName::Employer, 'owner@example.test');
        $company = $this->company($owner);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/employer/companies/{$company->id}/invitations", [
            'email' => '  NEW.MANAGER@EXAMPLE.TEST ',
            'role' => CompanyInvitation::ROLE_MANAGER,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.email', 'new.manager@example.test')
            ->assertJsonPath('data.role', CompanyInvitation::ROLE_MANAGER)
            ->assertJsonPath('data.status', CompanyInvitation::STATUS_PENDING)
            ->assertJsonPath('data.company.id', $company->id)
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.token_hash')
            ->assertJsonMissingPath('data.active_key');

        $invitation = CompanyInvitation::query()->sole();
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $invitation->token_hash);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $invitation->active_key);
        $this->assertArrayNotHasKey('token_hash', $invitation->toArray());
        $this->assertArrayNotHasKey('active_key', $invitation->toArray());

        $rawToken = null;
        Notification::assertSentOnDemand(
            CompanyInvitationNotification::class,
            function (
                CompanyInvitationNotification $notification,
                array $channels,
                AnonymousNotifiable $notifiable,
            ) use (&$rawToken): bool {
                $this->assertInstanceOf(ShouldQueue::class, $notification);
                $this->assertInstanceOf(ShouldBeEncrypted::class, $notification);
                $this->assertTrue($notification->afterCommit);
                $this->assertSame('notifications', $notification->queue);
                $this->assertSame(['mail'], $channels);
                $this->assertSame('new.manager@example.test', $notifiable->routes['mail']);

                $queuedJob = (new SendQueuedNotifications($notifiable, $notification, $channels))
                    ->onQueue($notification->queue);
                $this->assertTrue($queuedJob->shouldBeEncrypted);
                $this->assertTrue($queuedJob->afterCommit);
                $this->assertSame('notifications', $queuedJob->queue);

                $url = $notification->toMail($notifiable)->actionUrl;
                $this->assertStringStartsWith(
                    'https://app.example.test/company-invitation#token=',
                    $url,
                );
                $rawToken = Str::after($url, '#token=');

                return true;
            },
        );

        $this->assertIsString($rawToken);
        $this->assertSame($invitation->token_hash, CompanyInvitation::hashToken($rawToken));
        $this->assertNotSame($rawToken, $invitation->token_hash);
        $this->assertNotSame($rawToken, $invitation->active_key);
        $this->assertStringNotContainsString(
            $rawToken,
            json_encode($invitation->getAttributes(), JSON_THROW_ON_ERROR),
        );
        $this->assertStringNotContainsString($rawToken, (string) $response->getContent());

        $this->getJson('/api/v1/employer/companies')
            ->assertOk()
            ->assertJsonPath('data.0.membership_role', 'owner');
        $this->getJson("/api/v1/employer/companies/{$company->id}/team")
            ->assertOk()
            ->assertJsonPath('data.membership_role', 'owner')
            ->assertJsonPath('data.can_manage_team', true)
            ->assertJsonPath('data.can_invite', true)
            ->assertJsonPath('data.members.0.email', $owner->email)
            ->assertJsonPath('data.invitations.0.email', 'new.manager@example.test');

        $audit = AuditLog::query()->where('action', 'company.invitation.created')->sole();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame($invitation->id, $audit->context['invitation_id']);
        $auditContext = json_encode($audit->context, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('new.manager@example.test', $auditContext);
        $this->assertStringNotContainsString($rawToken, $auditContext);
    }

    public function test_team_authorization_is_member_read_owner_write_and_admin_cannot_bypass_routes(): void
    {
        Notification::fake();
        $owner = $this->user(RoleName::Employer, 'owner@example.test');
        $manager = $this->user(RoleName::Employer, 'manager@example.test');
        $intruder = $this->user(RoleName::Employer, 'intruder@example.test');
        $admin = $this->user(RoleName::Admin, 'admin@example.test');
        $candidate = $this->user(RoleName::Candidate, 'candidate@example.test');
        $company = $this->company($owner);
        $company->members()->attach($manager->id, ['role' => 'manager']);

        Sanctum::actingAs($manager);
        $this->getJson("/api/v1/employer/companies/{$company->id}/team")
            ->assertOk()
            ->assertJsonPath('data.membership_role', 'manager')
            ->assertJsonPath('data.can_manage_team', false)
            ->assertJsonPath('data.can_invite', false);
        $this->postJson("/api/v1/employer/companies/{$company->id}/invitations", [
            'email' => 'new@example.test',
        ])->assertForbidden();

        Sanctum::actingAs($intruder);
        $this->getJson("/api/v1/employer/companies/{$company->id}/team")->assertForbidden();
        $this->postJson("/api/v1/employer/companies/{$company->id}/invitations", [
            'email' => 'new@example.test',
        ])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/employer/companies/{$company->id}/team")->assertForbidden();
        $this->postJson("/api/v1/employer/companies/{$company->id}/invitations", [
            'email' => 'new@example.test',
        ])->assertForbidden();

        Sanctum::actingAs($candidate);
        $this->getJson("/api/v1/employer/companies/{$company->id}/team")->assertForbidden();

        Notification::assertNothingSent();
        $this->assertDatabaseCount('company_invitations', 0);
    }

    public function test_inviting_requires_a_verified_owner_and_verified_company(): void
    {
        Notification::fake();
        $unverifiedOwner = $this->user(
            RoleName::Employer,
            'unverified-owner@example.test',
            verified: false,
        );
        $verifiedCompany = $this->company($unverifiedOwner);
        Sanctum::actingAs($unverifiedOwner);
        $this->getJson("/api/v1/employer/companies/{$verifiedCompany->id}/team")
            ->assertForbidden();
        $this->postJson("/api/v1/employer/companies/{$verifiedCompany->id}/invitations", [
            'email' => 'manager-one@example.test',
        ])->assertForbidden();

        $verifiedOwner = $this->user(RoleName::Employer, 'verified-owner@example.test');
        $pendingCompany = $this->company($verifiedOwner, verified: false);
        Sanctum::actingAs($verifiedOwner);
        $this->getJson("/api/v1/employer/companies/{$pendingCompany->id}/team")
            ->assertOk()
            ->assertJsonPath('data.can_manage_team', true)
            ->assertJsonPath('data.can_invite', false);
        $this->postJson("/api/v1/employer/companies/{$pendingCompany->id}/invitations", [
            'email' => 'manager-two@example.test',
        ])->assertUnprocessable()->assertJsonValidationErrors('company');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('company_invitations', 0);
    }

    public function test_duplicate_invitation_is_blocked_and_an_expired_address_can_be_reinvited(): void
    {
        Notification::fake();
        $owner = $this->user(RoleName::Employer, 'owner@example.test');
        $company = $this->company($owner);
        Sanctum::actingAs($owner);
        $path = "/api/v1/employer/companies/{$company->id}/invitations";

        $this->postJson($path, ['email' => 'repeat@example.test'])->assertCreated();
        $first = CompanyInvitation::query()->sole();

        $this->postJson($path, ['email' => 'REPEAT@EXAMPLE.TEST'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $first->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->postJson($path, ['email' => 'repeat@example.test'])->assertCreated();

        $this->assertDatabaseCount('company_invitations', 2);
        $this->assertNull($first->refresh()->active_key);
        $this->assertSame(CompanyInvitation::STATUS_EXPIRED, $first->status());
        $this->assertSame(
            1,
            CompanyInvitation::query()->whereNotNull('active_key')->count(),
        );
    }

    public function test_existing_members_candidate_accounts_and_company_active_limit_are_blocked(): void
    {
        Notification::fake();
        $owner = $this->user(RoleName::Employer, 'owner@example.test');
        $member = $this->user(RoleName::Employer, 'member@example.test');
        $candidate = $this->user(RoleName::Candidate, 'candidate@example.test');
        $company = $this->company($owner);
        $company->members()->attach($member->id, ['role' => 'manager']);
        Sanctum::actingAs($owner);
        $path = "/api/v1/employer/companies/{$company->id}/invitations";

        $this->postJson($path, ['email' => $member->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->postJson($path, ['email' => $candidate->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        foreach (range(1, 25) as $index) {
            $email = "pending-{$index}@example.test";
            $this->invitation($company, $owner, $email);
        }

        $this->postJson($path, ['email' => 'over-limit@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('company_invitations', 25);
    }

    public function test_matching_verified_employer_accepts_once_and_receives_manager_membership(): void
    {
        $owner = $this->user(RoleName::Employer, 'owner@example.test');
        $invitee = $this->user(RoleName::Employer, 'new.manager@example.test');
        $company = $this->company($owner);
        [$invitation, $token] = $this->invitation($company, $owner, $invitee->email);

        $this->postJson('/api/v1/company-invitations/preview', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.company.id', $company->id)
            ->assertJsonPath('data.email_hint', 'n***@example.test')
            ->assertJsonPath('data.status', CompanyInvitation::STATUS_PENDING)
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.token');

        Sanctum::actingAs($invitee);
        $response = $this->postJson('/api/v1/company-invitations/accept', ['token' => $token]);
        $response
            ->assertOk()
            ->assertJsonPath('data.id', $invitation->id)
            ->assertJsonPath('data.status', CompanyInvitation::STATUS_ACCEPTED)
            ->assertJsonPath('data.company.id', $company->id)
            ->assertJsonMissingPath('data.token_hash')
            ->assertJsonMissingPath('data.active_key');

        $this->assertDatabaseHas('company_members', [
            'company_id' => $company->id,
            'user_id' => $invitee->id,
            'role' => CompanyInvitation::ROLE_MANAGER,
        ]);
        $this->assertDatabaseHas('company_invitations', [
            'id' => $invitation->id,
            'accepted_by' => $invitee->id,
            'active_key' => null,
        ]);

        $this->postJson('/api/v1/company-invitations/accept', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.status', CompanyInvitation::STATUS_ACCEPTED);
        $this->assertSame(
            1,
            $company->memberships()->where('user_id', $invitee->id)->count(),
        );
        $this->assertSame(
            1,
            AuditLog::query()->where('action', 'company.invitation.accepted')->count(),
        );

        $this->getJson('/api/v1/employer/companies')
            ->assertOk()
            ->assertJsonPath('data.0.membership_role', CompanyInvitation::ROLE_MANAGER);
        $this->getJson("/api/v1/employer/companies/{$company->id}/team")
            ->assertOk()
            ->assertJsonPath('data.membership_role', CompanyInvitation::ROLE_MANAGER)
            ->assertJsonPath('data.can_manage_team', false);

        $audit = AuditLog::query()->where('action', 'company.invitation.accepted')->sole();
        $context = json_encode($audit->context, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($invitee->email, $context);
        $this->assertStringNotContainsString($token, $context);
    }

    public function test_wrong_unverified_candidate_expired_revoked_and_unverified_company_acceptance_are_rejected(): void
    {
        $owner = $this->user(RoleName::Employer, 'owner@example.test');
        $company = $this->company($owner);

        $target = $this->user(RoleName::Employer, 'target@example.test');
        [, $targetToken] = $this->invitation($company, $owner, $target->email);
        $wrongUser = $this->user(RoleName::Employer, 'wrong@example.test');
        Sanctum::actingAs($wrongUser);
        $this->postJson('/api/v1/company-invitations/accept', ['token' => $targetToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $unverified = $this->user(
            RoleName::Employer,
            'unverified@example.test',
            verified: false,
        );
        [, $unverifiedToken] = $this->invitation($company, $owner, $unverified->email);
        Sanctum::actingAs($unverified);
        $this->postJson('/api/v1/company-invitations/accept', ['token' => $unverifiedToken])
            ->assertForbidden();

        $candidate = $this->user(RoleName::Candidate, 'candidate@example.test');
        [, $candidateToken] = $this->invitation($company, $owner, $candidate->email);
        Sanctum::actingAs($candidate);
        $this->postJson('/api/v1/company-invitations/accept', ['token' => $candidateToken])
            ->assertForbidden();

        $expired = $this->user(RoleName::Employer, 'expired@example.test');
        [$expiredInvitation, $expiredToken] = $this->invitation(
            $company,
            $owner,
            $expired->email,
            ['expires_at' => now()->subMinute()],
        );
        Sanctum::actingAs($expired);
        $this->postJson('/api/v1/company-invitations/accept', ['token' => $expiredToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $revoked = $this->user(RoleName::Employer, 'revoked@example.test');
        [, $revokedToken] = $this->invitation(
            $company,
            $owner,
            $revoked->email,
            [
                'active_key' => null,
                'revoked_at' => now(),
            ],
        );
        Sanctum::actingAs($revoked);
        $this->postJson('/api/v1/company-invitations/accept', ['token' => $revokedToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        [, $unicodeToken] = $this->invitation($company, $owner, 'žiga@example.test');

        $this->postJson('/api/v1/company-invitations/preview', ['token' => $expiredToken])
            ->assertOk()
            ->assertJsonPath('data.status', CompanyInvitation::STATUS_EXPIRED);
        $this->postJson('/api/v1/company-invitations/preview', ['token' => $revokedToken])
            ->assertOk()
            ->assertJsonPath('data.status', CompanyInvitation::STATUS_REVOKED);
        $this->postJson('/api/v1/company-invitations/preview', ['token' => $unicodeToken])
            ->assertOk()
            ->assertJsonPath('data.email_hint', 'ž***@example.test');
        $this->postJson('/api/v1/company-invitations/preview', ['token' => str_repeat('f', 64)])
            ->assertNotFound();

        $unavailableCompanyUser = $this->user(
            RoleName::Employer,
            'company-unavailable@example.test',
        );
        [, $unavailableCompanyToken] = $this->invitation(
            $company,
            $owner,
            $unavailableCompanyUser->email,
        );
        $company->forceFill([
            'verification_status' => CompanyVerificationStatus::Pending,
            'verified_at' => null,
        ])->save();
        Sanctum::actingAs($unavailableCompanyUser);
        $this->postJson('/api/v1/company-invitations/accept', [
            'token' => $unavailableCompanyToken,
        ])->assertUnprocessable()->assertJsonValidationErrors('company');

        $this->assertSame(CompanyInvitation::STATUS_EXPIRED, $expiredInvitation->refresh()->status());
        $this->assertDatabaseCount('company_members', 1);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'company.invitation.accepted']);
    }

    public function test_owner_revokes_idempotently_and_cross_company_ids_are_scoped(): void
    {
        $owner = $this->user(RoleName::Employer, 'owner@example.test');
        $otherOwner = $this->user(RoleName::Employer, 'other-owner@example.test');
        $invitee = $this->user(RoleName::Employer, 'invitee@example.test');
        $company = $this->company($owner);
        $otherCompany = $this->company($otherOwner);
        [$invitation, $token] = $this->invitation($company, $owner, $invitee->email);
        [$otherInvitation] = $this->invitation(
            $otherCompany,
            $otherOwner,
            'other-invitee@example.test',
        );
        [$expiredInvitation] = $this->invitation(
            $company,
            $owner,
            'expired-invitee@example.test',
        );
        $expiredInvitation->forceFill(['expires_at' => now()->subMinute()])->save();

        Sanctum::actingAs($owner);
        $path = "/api/v1/employer/companies/{$company->id}/invitations/{$invitation->id}";
        $this->deleteJson($path)->assertNoContent();
        $this->deleteJson($path)->assertNoContent();
        $this->deleteJson(
            "/api/v1/employer/companies/{$company->id}/invitations/{$expiredInvitation->id}",
        )->assertNoContent();
        $this->deleteJson(
            "/api/v1/employer/companies/{$company->id}/invitations/{$otherInvitation->id}",
        )->assertNotFound();

        $invitation->refresh();
        $this->assertNull($invitation->active_key);
        $this->assertSame(CompanyInvitation::STATUS_REVOKED, $invitation->status());
        $this->assertNull($expiredInvitation->refresh()->active_key);
        $this->assertSame(CompanyInvitation::STATUS_EXPIRED, $expiredInvitation->status());
        $this->assertSame(
            1,
            AuditLog::query()->where('action', 'company.invitation.revoked')->count(),
        );

        Sanctum::actingAs($invitee);
        $this->postJson('/api/v1/company-invitations/accept', ['token' => $token])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
        $this->assertDatabaseMissing('company_members', [
            'company_id' => $company->id,
            'user_id' => $invitee->id,
        ]);
    }

    private function user(RoleName $roleName, string $email, bool $verified = true): User
    {
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        return User::factory()->create([
            'email' => $email,
            'email_verified_at' => $verified ? now() : null,
            'role_id' => $role->id,
        ]);
    }

    private function company(User $owner, bool $verified = true): Company
    {
        $company = Company::query()->create([
            'name' => 'Podjetje '.Str::random(8),
            'slug' => 'podjetje-'.Str::lower(Str::random(12)),
            'verification_status' => $verified
                ? CompanyVerificationStatus::Verified
                : CompanyVerificationStatus::Pending,
            'verified_at' => $verified ? now() : null,
        ]);
        $company->members()->attach($owner->id, ['role' => 'owner']);

        return $company;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: CompanyInvitation, 1: string}
     */
    private function invitation(
        Company $company,
        User $inviter,
        string $email,
        array $overrides = [],
    ): array {
        $token = bin2hex(random_bytes(32));
        $attributes = [
            'invited_by' => $inviter->id,
            'email' => Str::lower($email),
            'role' => CompanyInvitation::ROLE_MANAGER,
            'token_hash' => CompanyInvitation::hashToken($token),
            'active_key' => CompanyInvitation::activeKey($company->id, Str::lower($email)),
            'expires_at' => now()->addWeek(),
            ...$overrides,
        ];

        return [$company->invitations()->create($attributes), $token];
    }
}
