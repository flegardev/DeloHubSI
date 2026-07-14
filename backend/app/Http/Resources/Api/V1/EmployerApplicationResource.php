<?php

namespace App\Http\Resources\Api\V1;

use App\Models\JobApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobApplication */
class EmployerApplicationResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly bool $includeDetails = false)
    {
        parent::__construct($resource);
    }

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
            'candidate' => [
                'id' => $this->candidateProfile->user->id,
                'name' => $this->candidateProfile->user->name,
                'email' => $this->candidateProfile->user->email,
                'profile' => new CandidateProfileResource($this->candidateProfile),
            ],
            'resume' => $this->includeDetails
                ? new EmployerResumeResource($this->resume)
                : new ResumeResource($this->resume),
            'history' => ApplicationStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
            'notes' => ApplicationNoteResource::collection($this->whenLoaded('notes')),
        ];
    }
}
