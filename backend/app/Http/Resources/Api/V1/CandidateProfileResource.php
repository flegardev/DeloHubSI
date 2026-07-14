<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CandidateProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CandidateProfile */
class CandidateProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'location_id' => $this->location_id,
            'location' => $this->location === null ? null : new LocationResource($this->location),
            'profile_type' => $this->profile_type->value,
            'headline' => $this->headline,
            'bio' => $this->bio,
            'phone' => $this->phone,
            'student_profile' => $this->studentProfile === null ? null : [
                'school_name' => $this->studentProfile->school_name,
                'study_program' => $this->studentProfile->study_program,
                'student_status_valid_until' => $this->studentProfile->student_status_valid_until?->toDateString(),
            ],
            'career_profile' => $this->careerProfile === null ? null : [
                'current_title' => $this->careerProfile->current_title,
                'years_experience' => $this->careerProfile->years_experience,
                'education_level' => $this->careerProfile->education_level,
                'desired_workplace' => $this->careerProfile->desired_workplace?->value,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
