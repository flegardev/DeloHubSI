<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin Company */
class CompanyTeamResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $userId = $user?->getAuthIdentifier();
        $membership = $this->memberships->firstWhere('user_id', $userId);
        $canManageTeam = Gate::allows('manageTeam', $this->resource);

        return [
            'company' => [
                'id' => $this->id,
                'name' => $this->name,
            ],
            'membership_role' => $membership?->role,
            'can_manage_team' => $canManageTeam,
            'can_invite' => $canManageTeam
                && $user instanceof User
                && $user->hasVerifiedEmail()
                && $this->isVerified(),
            'members' => CompanyMemberResource::collection($this->memberships),
            'invitations' => CompanyInvitationResource::collection($this->invitations),
        ];
    }
}
