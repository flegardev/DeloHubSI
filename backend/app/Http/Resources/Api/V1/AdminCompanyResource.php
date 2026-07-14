<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;

/** @mixin Company */
class AdminCompanyResource extends CompanyResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User|null $owner */
        $owner = $this->relationLoaded('memberships')
            ? $this->memberships->firstWhere('role', 'owner')?->user
            : null;

        return [
            ...parent::toArray($request),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'owner' => $owner === null ? null : [
                'id' => $owner->id,
                'name' => $owner->name,
                'email' => $owner->email,
            ],
        ];
    }
}
