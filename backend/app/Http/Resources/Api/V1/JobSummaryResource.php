<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Job */
class JobSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'type' => $this->type->value,
            'location' => $this->location->name,
            'workplace' => $this->workplace->value,
            'compensation' => $this->compensation(),
            'published_at' => $this->published_at?->toIso8601String(),
            'featured' => $this->featured,
            'company' => new CompanySummaryResource($this->company),
            'skills' => $this->skills->pluck('name')->values()->all(),
        ];
    }
}
