<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/** @mixin DatabaseNotification */
class CandidateNotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->data;

        return [
            'id' => $this->id,
            'kind' => (string) ($data['kind'] ?? 'notification'),
            'type' => (string) ($data['type'] ?? $data['kind'] ?? 'notification'),
            'title' => (string) ($data['title'] ?? ''),
            'message' => (string) ($data['message'] ?? ''),
            'job_alert_id' => $data['job_alert_id'] ?? null,
            'alert_name' => (string) ($data['alert_name'] ?? ''),
            'match_count' => (int) ($data['match_count'] ?? $data['matched_count'] ?? 0),
            'matched_count' => (int) ($data['matched_count'] ?? $data['match_count'] ?? 0),
            'jobs' => is_array($data['jobs'] ?? null) ? $data['jobs'] : [],
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
