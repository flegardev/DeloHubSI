<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompanyInvitationTokenRequest;
use App\Http\Resources\Api\V1\CompanyInvitationPreviewResource;
use App\Http\Resources\Api\V1\CompanyInvitationResource;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyInvitationController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function preview(CompanyInvitationTokenRequest $request): CompanyInvitationPreviewResource
    {
        $invitation = CompanyInvitation::query()
            ->with('company')
            ->where('token_hash', CompanyInvitation::hashToken($this->token($request)))
            ->firstOrFail();

        return new CompanyInvitationPreviewResource($invitation);
    }

    public function accept(CompanyInvitationTokenRequest $request): CompanyInvitationResource
    {
        $user = $this->user($request);

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => ['Verify your email address before accepting this invitation.'],
            ]);
        }

        $tokenHash = CompanyInvitation::hashToken($this->token($request));
        $email = Str::lower(trim($user->email));

        $invitation = DB::transaction(function () use ($tokenHash, $email, $user): CompanyInvitation {
            $locked = CompanyInvitation::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->accepted_at !== null) {
                if ($locked->accepted_by === $user->id) {
                    return $locked;
                }

                throw ValidationException::withMessages([
                    'token' => ['This invitation is no longer available.'],
                ]);
            }

            if ($locked->revoked_at !== null || $locked->expires_at->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'token' => ['This invitation is no longer available.'],
                ]);
            }

            if (! hash_equals($locked->email, $email)) {
                throw ValidationException::withMessages([
                    'email' => ['Sign in with the email address that received this invitation.'],
                ]);
            }

            $company = Company::query()->lockForUpdate()->findOrFail($locked->company_id);

            if (! $company->isVerified()) {
                throw ValidationException::withMessages([
                    'company' => ['The company must be verified before accepting this invitation.'],
                ]);
            }

            CompanyMember::query()->firstOrCreate(
                [
                    'company_id' => $company->id,
                    'user_id' => $user->id,
                ],
                ['role' => CompanyInvitation::ROLE_MANAGER],
            );

            $locked->forceFill([
                'accepted_by' => $user->id,
                'accepted_at' => now(),
                'active_key' => null,
            ])->save();

            $this->auditLogger->record(
                $user,
                'company.invitation.accepted',
                $company,
                [
                    'invitation_id' => $locked->id,
                    'member_id' => $user->id,
                    'role' => CompanyInvitation::ROLE_MANAGER,
                ],
            );

            return $locked;
        });

        return new CompanyInvitationResource(
            $invitation->load(['company', 'invitedBy', 'acceptedBy']),
        );
    }

    private function token(CompanyInvitationTokenRequest $request): string
    {
        return (string) $request->validated('token');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
