<?php

namespace App\Http\Resources\Api\V1;

use App\Models\JobApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobApplication */
class CandidateApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'cover_message' => $this->cover_message,
            'submitted_at' => $this->submitted_at->toIso8601String(),
            'withdrawn_at' => $this->withdrawn_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'job' => new JobSummaryResource($this->job),
            'resume' => new ResumeResource($this->resume),
            'history' => CandidateApplicationStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
        ];
    }
}
