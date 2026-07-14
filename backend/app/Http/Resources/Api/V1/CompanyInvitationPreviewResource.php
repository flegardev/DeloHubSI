<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CompanyInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin CompanyInvitation */
class CompanyInvitationPreviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'company' => CompanySummaryResource::make($this->whenLoaded('company')),
            'email_hint' => $this->maskedEmail(),
            'role' => $this->role,
            'status' => $this->status(),
            'expires_at' => $this->expires_at->toIso8601String(),
        ];
    }

    private function maskedEmail(): string
    {
        $separator = strrpos($this->email, '@');

        if ($separator === false) {
            return '***';
        }

        return Str::substr($this->email, 0, 1).'***'.substr($this->email, $separator);
    }
}
