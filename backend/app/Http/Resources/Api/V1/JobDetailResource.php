<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\JobType;
use App\Models\CareerJobDetail;
use App\Models\Job;
use App\Models\StudentJobDetail;
use Illuminate\Http\Request;

/** @mixin Job */
class JobDetailResource extends JobSummaryResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'description' => $this->description,
            'category' => new CategoryResource($this->category),
            'expires_at' => $this->expires_at?->toDateString(),
            'details' => $this->type === JobType::Student
                ? $this->studentDetails($this->studentDetails)
                : $this->careerDetails($this->careerDetails),
        ];
    }

    /** @return array<string, mixed>|null */
    private function studentDetails(?StudentJobDetail $details): ?array
    {
        if ($details === null) {
            return null;
        }

        return [
            'gross_hourly_rate' => $details->gross_hourly_rate,
            'estimated_net_hourly_rate' => $details->estimated_net_hourly_rate,
            'weekly_hours' => $details->weekly_hours,
            'schedule' => $details->schedule,
            'student_status_required' => $details->student_status_required,
            'minimum_age' => $details->minimum_age,
            'start_date' => $details->start_date?->toDateString(),
            'end_date' => $details->end_date?->toDateString(),
            'work_type' => $details->work_type,
            'referral_required' => $details->referral_required,
            'paid_training' => $details->paid_training,
        ];
    }

    /** @return array<string, mixed>|null */
    private function careerDetails(?CareerJobDetail $details): ?array
    {
        if ($details === null) {
            return null;
        }

        return [
            'salary_min' => $details->salary_min,
            'salary_max' => $details->salary_max,
            'salary_basis' => $details->salary_basis,
            'salary_type' => $details->salary_type,
            'employment_type' => $details->employment_type,
            'contract_type' => $details->contract_type,
            'seniority_level' => $details->seniority_level,
            'experience_years' => $details->experience_years,
            'education_level' => $details->education_level,
            'visa_support' => $details->visa_support,
            'benefits' => $details->benefits ?? [],
            'probation_months' => $details->probation_months,
            'application_deadline' => $details->application_deadline?->toDateString(),
        ];
    }
}
