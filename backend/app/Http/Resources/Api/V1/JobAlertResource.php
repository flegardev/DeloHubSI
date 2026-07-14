<?php

namespace App\Http\Resources\Api\V1;

use App\Models\JobAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobAlert */
class JobAlertResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'keywords' => $this->keywords,
            'job_type' => $this->job_type?->value,
            'workplace' => $this->workplace?->value,
            'category_id' => $this->category_id,
            'location_id' => $this->location_id,
            'category' => $this->category === null ? null : new CategoryResource($this->category),
            'location' => $this->location === null ? null : new LocationResource($this->location),
            'frequency' => $this->frequency->value,
            'is_active' => $this->is_active,
            'last_checked_at' => $this->last_checked_at?->toIso8601String(),
            'next_run_at' => $this->next_run_at->toIso8601String(),
            'last_sent_at' => $this->last_sent_at?->toIso8601String(),
            'last_match_count' => $this->last_match_count,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
