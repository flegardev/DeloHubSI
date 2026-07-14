<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Http\Request;

/** @mixin PrivacyRequest */
class AdminPrivacyRequestResource extends PrivacyRequestResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User|null $candidate */
        $candidate = $this->relationLoaded('user') ? $this->user : null;

        return [
            ...parent::toArray($request),
            'candidate' => $candidate === null ? null : [
                'id' => $candidate->id,
                'name' => $candidate->name,
                'email' => $candidate->email,
                'anonymized_at' => $candidate->anonymized_at?->toIso8601String(),
            ],
        ];
    }
}
