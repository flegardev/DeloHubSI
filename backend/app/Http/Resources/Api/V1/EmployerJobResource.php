<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Job;
use Illuminate\Http\Request;

/** @mixin Job */
class EmployerJobResource extends JobDetailResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'company_id' => $this->company_id,
            'category_id' => $this->category_id,
            'location_id' => $this->location_id,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at?->toDateString(),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'is_public' => $this->isPubliclyVisible(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'applications_count' => (int) ($this->applications_count ?? $this->applications()->count()),
            'moderation_status' => $this->moderation_status->value,
            'moderation_note' => $this->moderation_note,
            'moderated_at' => $this->moderated_at?->toIso8601String(),
            'moderator' => $this->moderator === null ? null : [
                'id' => $this->moderator->id,
                'name' => $this->moderator->name,
            ],
        ];
    }
}
