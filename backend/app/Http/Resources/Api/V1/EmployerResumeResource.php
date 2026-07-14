<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class EmployerResumeResource extends ResumeResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if (! $this->isAvailable()) {
            return [
                ...parent::toArray($request),
                'download_url' => null,
                'expires_at' => null,
            ];
        }

        $expiresAt = now()->addMinutes((int) config('resumes.download_ttl_minutes'));

        return [
            ...parent::toArray($request),
            'download_url' => URL::temporarySignedRoute(
                'resumes.download',
                $expiresAt,
                ['resume' => $this->resource],
            ),
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }
}
