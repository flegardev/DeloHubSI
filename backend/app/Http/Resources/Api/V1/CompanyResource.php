<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'registration_number' => $this->registration_number,
            'description' => $this->description,
            'website' => $this->website_url,
            'logo_url' => $this->logo_url,
            'verification_status' => $this->verification_status->value,
            'verified' => $this->isVerified(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'membership_role' => $this->whenLoaded(
                'memberships',
                fn (): ?string => $this->memberships->first()?->role,
            ),
            'latest_verification' => CompanyVerificationResource::make(
                $this->whenLoaded('latestVerification'),
            ),
        ];
    }
}
