<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Events\PasswordReset as PasswordResetEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_candidate_can_register(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana Novak',
            'email' => 'ana@example.si',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'role' => RoleName::Candidate->value,
            'device_name' => 'test-suite',
            'terms_accepted' => true,
            'terms_version' => '2026-07-13',
            'privacy_version' => '2026-07-13',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'ana@example.si')
            ->assertJsonPath('data.user.role', RoleName::Candidate->value)
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonStructure(['data' => ['user', 'token']]);

        $this->assertDatabaseHas('users', ['email' => 'ana@example.si']);
        $this->assertDatabaseHas('policy_acceptances', [
            'policy' => 'terms',
            'version' => '2026-07-13',
        ]);
        $this->assertDatabaseHas('policy_acceptances', [
            'policy' => 'privacy',
            'version' => '2026-07-13',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        Notification::assertSentTo(
            User::query()->where('email', 'ana@example.si')->firstOrFail(),
            VerifyEmailNotification::class,
        );
    }

    public function test_admin_role_cannot_be_self_assigned(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Bad Actor',
            'email' => 'bad@example.si',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'role' => RoleName::Admin->value,
            'terms_accepted' => true,
            'terms_version' => '2026-07-13',
            'privacy_version' => '2026-07-13',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_user_can_login_read_profile_and_logout(): void
    {
        $role = Role::query()->where('name', RoleName::Employer->value)->firstOrFail();
        $user = User::factory()->create([
            'email' => 'employer@example.si',
            'password' => 'SecurePass123!',
            'role_id' => $role->id,
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'SecurePass123!',
            'device_name' => 'test-suite',
        ])->assertOk();

        $token = $login->json('data.token');
        $storedToken = $user->tokens()->firstOrFail();
        $this->assertNotNull($storedToken->expires_at);
        $this->assertTrue($storedToken->expires_at->isAfter(now()->addDays(6)));
        $this->assertTrue($storedToken->expires_at->isBefore(now()->addDays(8)));

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.role', RoleName::Employer->value);

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_authenticated_user_can_revoke_all_bearer_tokens(): void
    {
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id]);
        $first = $user->createToken('first', ['*'], now()->addWeek());
        $user->createToken('second', ['*'], now()->addWeek());

        $this->withToken($first->plainTextToken)
            ->deleteJson('/api/v1/auth/tokens')
            ->assertOk()
            ->assertJsonPath('data.revoked_tokens', 2);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unverified_accounts_keep_auth_utilities_but_cannot_use_sensitive_role_routes(): void
    {
        Notification::fake();
        $candidateRole = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $candidate = User::factory()->unverified()->create(['role_id' => $candidateRole->id]);
        Sanctum::actingAs($candidate);

        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->postJson('/api/v1/auth/email/verification-notification')->assertAccepted();
        $this->getJson('/api/v1/candidate/profile')->assertForbidden();

        $employerRole = Role::query()->where('name', RoleName::Employer->value)->firstOrFail();
        $employer = User::factory()->unverified()->create(['role_id' => $employerRole->id]);
        Sanctum::actingAs($employer);

        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->getJson('/api/v1/employer/companies')->assertForbidden();
        $this->postJson('/api/v1/employer/companies', ['name' => 'Blocked company'])->assertForbidden();
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'missing@example.si',
            'password' => 'not-the-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_signed_link_verifies_email_address(): void
    {
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $user = User::factory()->unverified()->create(['role_id' => $role->id]);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->getJson($url)->assertOk();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_email_links_to_frontend_with_the_exact_signed_backend_url(): void
    {
        config()->set('invitations.frontend_url', 'https://app.example.test');
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $user = User::factory()->unverified()->create(['role_id' => $role->id]);
        $mail = (new VerifyEmailNotification)->toMail($user);
        $frontendUrl = (string) $mail->actionUrl;

        $this->assertSame('https', parse_url($frontendUrl, PHP_URL_SCHEME));
        $this->assertSame('app.example.test', parse_url($frontendUrl, PHP_URL_HOST));
        $this->assertSame('/verify-email', parse_url($frontendUrl, PHP_URL_PATH));

        parse_str((string) parse_url($frontendUrl, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('verification_url', $query);
        $verificationUrl = (string) $query['verification_url'];
        $this->assertStringContainsString('/api/v1/auth/email/verify/'.$user->id.'/', $verificationUrl);
        $this->assertStringContainsString('signature=', $verificationUrl);

        $this->getJson($verificationUrl)->assertOk();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_password_reset_request_is_enumeration_safe_and_queues_an_encrypted_notification(): void
    {
        Notification::fake();
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $user = User::factory()->create([
            'email' => 'recovery@example.si',
            'role_id' => $role->id,
        ]);

        $existing = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'Recovery@Example.si',
        ])->assertAccepted();
        $missing = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'missing@example.si',
        ])->assertAccepted();

        $this->assertSame($existing->json('message'), $missing->json('message'));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_password_reset_changes_the_password_revokes_tokens_and_consumes_the_link(): void
    {
        Event::fake([PasswordResetEvent::class]);
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $user = User::factory()->create([
            'email' => 'reset@example.si',
            'password' => 'OldPassword123!',
            'role_id' => $role->id,
        ]);
        $user->createToken('first');
        $user->createToken('second');
        $token = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword456!', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Event::assertDispatched(PasswordResetEvent::class);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'AnotherPassword789!',
            'password_confirmation' => 'AnotherPassword789!',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_password_reset_rejects_weak_passwords_and_invalid_tokens(): void
    {
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $user = User::factory()->create([
            'email' => 'invalid-reset@example.si',
            'password' => 'OldPassword123!',
            'role_id' => $role->id,
        ]);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->assertTrue(Hash::check('OldPassword123!', $user->fresh()->password));
    }

    public function test_password_reset_notification_uses_a_frontend_fragment_for_the_secret(): void
    {
        config()->set('invitations.frontend_url', 'https://app.example.test');
        $role = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
        $user = User::factory()->create([
            'email' => 'private-link@example.si',
            'role_id' => $role->id,
        ]);
        $mail = (new ResetPasswordNotification('reset-token'))->toMail($user);
        $frontendUrl = (string) $mail->actionUrl;

        $this->assertSame('https', parse_url($frontendUrl, PHP_URL_SCHEME));
        $this->assertSame('app.example.test', parse_url($frontendUrl, PHP_URL_HOST));
        $this->assertSame('/reset-password', parse_url($frontendUrl, PHP_URL_PATH));
        $this->assertNull(parse_url($frontendUrl, PHP_URL_QUERY));

        parse_str((string) parse_url($frontendUrl, PHP_URL_FRAGMENT), $fragment);
        $this->assertSame('reset-token', $fragment['token'] ?? null);
        $this->assertSame($user->email, $fragment['email'] ?? null);
    }
}
