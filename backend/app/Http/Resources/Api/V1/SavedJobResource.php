<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SavedJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SavedJob */
class SavedJobResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_id' => $this->job_id,
            'saved_at' => $this->created_at?->toIso8601String(),
            'job' => new JobSummaryResource($this->job),
        ];
    }
}
