<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CompanyInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyInvitation */
class CompanyInvitationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'company' => CompanySummaryResource::make($this->whenLoaded('company')),
            'invited_by' => $this->whenLoaded('invitedBy', fn (): ?array => $this->invitedBy === null ? null : [
                'id' => $this->invitedBy->id,
                'name' => $this->invitedBy->name,
            ]),
            'accepted_by' => $this->whenLoaded('acceptedBy', fn (): ?array => $this->acceptedBy === null ? null : [
                'id' => $this->acceptedBy->id,
                'name' => $this->acceptedBy->name,
            ]),
        ];
    }
}
