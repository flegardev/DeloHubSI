<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCompanyInvitationRequest;
use App\Http\Resources\Api\V1\CompanyInvitationResource;
use App\Http\Resources\Api\V1\CompanyTeamResource;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EmployerCompanyTeamController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function show(Company $company): CompanyTeamResource
    {
        Gate::authorize('viewTeam', $company);

        $company->load(['memberships.user']);
        $company->setRelation(
            'invitations',
            $company->invitations()
                ->with(['invitedBy', 'acceptedBy'])
                ->latest('id')
                ->limit(50)
                ->get(),
        );

        return new CompanyTeamResource($company);
    }

    public function store(StoreCompanyInvitationRequest $request, Company $company): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => ['Verify your email address before inviting team members.'],
            ]);
        }

        if (! $company->isVerified()) {
            throw ValidationException::withMessages([
                'company' => ['The company must be verified before inviting team members.'],
            ]);
        }

        $email = (string) $request->validated('email');

        /** @var array{0: CompanyInvitation, 1: string} $result */
        $result = DB::transaction(function () use ($company, $email, $user): array {
            $lockedCompany = Company::query()->lockForUpdate()->findOrFail($company->id);

            if (! $lockedCompany->isVerified()) {
                throw ValidationException::withMessages([
                    'company' => ['The company must be verified before inviting team members.'],
                ]);
            }

            $now = now();
            CompanyInvitation::query()
                ->where('company_id', $lockedCompany->id)
                ->whereNotNull('active_key')
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '<=', $now)
                ->update([
                    'active_key' => null,
                    'updated_at' => $now,
                ]);

            $existingUser = User::query()->with('role')->where('email', $email)->first();

            if ($existingUser !== null && ! $existingUser->hasRole(RoleName::Employer)) {
                throw ValidationException::withMessages([
                    'email' => ['This email address cannot be invited to an employer team.'],
                ]);
            }

            if ($existingUser !== null && $lockedCompany->memberships()->where('user_id', $existingUser->id)->exists()) {
                throw ValidationException::withMessages([
                    'email' => ['This email address already belongs to the company team.'],
                ]);
            }

            $activeKey = CompanyInvitation::activeKey($lockedCompany->id, $email);

            if (CompanyInvitation::query()->where('active_key', $activeKey)->exists()) {
                throw ValidationException::withMessages([
                    'email' => ['An active invitation already exists for this email address.'],
                ]);
            }

            $maxActive = (int) config('invitations.max_active_per_company', 25);
            $activeCount = CompanyInvitation::query()
                ->where('company_id', $lockedCompany->id)
                ->whereNotNull('active_key')
                ->count();

            if ($activeCount >= $maxActive) {
                throw ValidationException::withMessages([
                    'email' => ['The company has reached its active invitation limit.'],
                ]);
            }

            $token = bin2hex(random_bytes(32));
            $ttlHours = max(1, (int) config('invitations.ttl_hours', 168));
            $invitation = $lockedCompany->invitations()->create([
                'invited_by' => $user->id,
                'email' => $email,
                'role' => CompanyInvitation::ROLE_MANAGER,
                'token_hash' => CompanyInvitation::hashToken($token),
                'active_key' => $activeKey,
                'expires_at' => $now->copy()->addHours($ttlHours),
            ]);

            $this->auditLogger->record(
                $user,
                'company.invitation.created',
                $lockedCompany,
                [
                    'invitation_id' => $invitation->id,
                    'role' => CompanyInvitation::ROLE_MANAGER,
                ],
            );

            return [$invitation, $token];
        });

        [$invitation, $token] = $result;
        Notification::route('mail', $invitation->email)->notify(new CompanyInvitationNotification(
            companyName: $company->name,
            inviterName: $user->name,
            token: $token,
            expiresAt: $invitation->expires_at->toIso8601String(),
        ));

        return (new CompanyInvitationResource(
            $invitation->load(['company', 'invitedBy', 'acceptedBy']),
        ))->response()->setStatusCode(201);
    }

    public function destroy(
        Request $request,
        Company $company,
        CompanyInvitation $invitation,
    ): Response {
        abort_unless($invitation->company_id === $company->id, 404);
        Gate::authorize('manageTeam', $company);
        $user = $this->user($request);

        DB::transaction(function () use ($company, $invitation, $user): void {
            $locked = CompanyInvitation::query()
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->findOrFail($invitation->id);

            if ($locked->accepted_at !== null) {
                throw ValidationException::withMessages([
                    'invitation' => ['An accepted invitation cannot be revoked.'],
                ]);
            }

            if ($locked->revoked_at !== null) {
                return;
            }

            if ($locked->expires_at->lessThanOrEqualTo(now())) {
                if ($locked->active_key !== null) {
                    $locked->forceFill(['active_key' => null])->save();
                }

                return;
            }

            $locked->forceFill([
                'active_key' => null,
                'revoked_at' => now(),
            ])->save();

            $this->auditLogger->record(
                $user,
                'company.invitation.revoked',
                $company,
                [
                    'invitation_id' => $locked->id,
                    'role' => $locked->role,
                ],
            );
        });

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
