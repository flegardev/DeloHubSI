<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\JobType;
use App\Enums\Workplace;
use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        $companyId = $this->input('company_id');

        if (! is_numeric($companyId)) {
            return true;
        }

        $company = Company::query()->find($companyId);

        return $company === null || Gate::allows('createJob', $company);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'type' => ['required', Rule::enum(JobType::class)],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['required', 'string', 'min:20', 'max:50000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'workplace' => ['required', Rule::enum(Workplace::class)],
            'expires_at' => ['nullable', 'date', 'after:today'],
            'skill_ids' => ['required', 'array', 'min:1', 'max:15'],
            'skill_ids.*' => ['integer', 'distinct', 'exists:skills,id'],

            'student_details' => ['required_if:type,'.JobType::Student->value, 'prohibited_if:type,'.JobType::Career->value, 'array'],
            'student_details.gross_hourly_rate' => ['required_if:type,'.JobType::Student->value, 'numeric', 'min:4', 'max:100'],
            'student_details.estimated_net_hourly_rate' => ['nullable', 'numeric', 'min:0', 'lte:student_details.gross_hourly_rate'],
            'student_details.weekly_hours' => ['nullable', 'integer', 'min:1', 'max:40'],
            'student_details.schedule' => ['nullable', 'string', 'max:255'],
            'student_details.student_status_required' => ['sometimes', 'boolean'],
            'student_details.minimum_age' => ['nullable', 'integer', 'min:15', 'max:99'],
            'student_details.start_date' => ['nullable', 'date'],
            'student_details.end_date' => ['nullable', 'date', 'after_or_equal:student_details.start_date'],
            'student_details.work_type' => ['sometimes', Rule::in(['temporary', 'recurring'])],
            'student_details.referral_required' => ['required_if:type,'.JobType::Student->value, 'boolean'],
            'student_details.paid_training' => ['required_if:type,'.JobType::Student->value, 'boolean'],

            'career_details' => ['required_if:type,'.JobType::Career->value, 'prohibited_if:type,'.JobType::Student->value, 'array'],
            'career_details.salary_min' => ['nullable', 'numeric', 'min:500', 'max:1000000'],
            'career_details.salary_max' => ['nullable', 'numeric', 'gte:career_details.salary_min', 'max:1000000'],
            'career_details.salary_basis' => ['required_if:type,'.JobType::Career->value, Rule::in(['monthly', 'annual'])],
            'career_details.salary_type' => ['sometimes', Rule::in(['gross', 'net'])],
            'career_details.employment_type' => ['required_if:type,'.JobType::Career->value, Rule::in(['full_time', 'part_time'])],
            'career_details.contract_type' => ['required_if:type,'.JobType::Career->value, Rule::in(['permanent', 'fixed_term'])],
            'career_details.seniority_level' => ['required_if:type,'.JobType::Career->value, Rule::in(['entry', 'mid', 'senior', 'lead'])],
            'career_details.experience_years' => ['nullable', 'integer', 'min:0', 'max:50'],
            'career_details.education_level' => ['nullable', 'string', 'max:255'],
            'career_details.visa_support' => ['sometimes', 'boolean'],
            'career_details.benefits' => ['nullable', 'array', 'max:20'],
            'career_details.benefits.*' => ['string', 'max:120'],
            'career_details.probation_months' => ['nullable', 'integer', 'min:0', 'max:24'],
            'career_details.application_deadline' => ['nullable', 'date'],
        ];
    }
}
