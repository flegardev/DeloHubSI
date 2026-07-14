<?php

namespace App\Services;

use App\Enums\CompanyVerificationStatus;
use App\Enums\JobType;
use App\Models\Job;
use Illuminate\Validation\ValidationException;

final class JobPublishability
{
    public function assert(Job $job): void
    {
        $job->loadMissing(['company', 'skills', 'studentDetails', 'careerDetails']);
        $errors = [];

        if ($job->company->verification_status !== CompanyVerificationStatus::Verified) {
            $errors['company_id'][] = 'The company must be verified before publishing jobs.';
        }

        if ($job->expires_at === null || ! $job->expires_at->isAfter(today())) {
            $errors['expires_at'][] = 'The expiration date must be in the future.';
        }

        if ($job->skills->isEmpty()) {
            $errors['skill_ids'][] = 'At least one skill is required before publishing.';
        }

        if ($job->type === JobType::Student) {
            $details = $job->studentDetails;

            if ($details === null || $details->weekly_hours === null || blank($details->schedule)) {
                $errors['student_details'][] = 'Weekly hours and schedule are required before publishing.';
            }

            if ($details?->estimated_net_hourly_rate !== null
                && $details->estimated_net_hourly_rate > $details->gross_hourly_rate) {
                $errors['student_details.estimated_net_hourly_rate'][] = 'The estimated net rate cannot exceed the gross rate.';
            }

            if ($details?->start_date !== null
                && $details->end_date !== null
                && $details->end_date->isBefore($details->start_date)) {
                $errors['student_details.end_date'][] = 'The end date cannot be before the start date.';
            }
        }

        if ($job->type === JobType::Career) {
            $details = $job->careerDetails;

            if ($details?->salary_min === null) {
                $errors['career_details.salary_min'][] = 'A minimum salary is required before publishing.';
            }

            if ($details?->salary_min !== null
                && $details->salary_max !== null
                && $details->salary_max < $details->salary_min) {
                $errors['career_details.salary_max'][] = 'The maximum salary cannot be lower than the minimum salary.';
            }

            if ($details?->application_deadline !== null && $details->application_deadline->isBefore(today())) {
                $errors['career_details.application_deadline'][] = 'The application deadline cannot be in the past.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
