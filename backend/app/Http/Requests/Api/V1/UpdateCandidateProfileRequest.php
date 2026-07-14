<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CandidateProfileType;
use App\Enums\Workplace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCandidateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'profile_type' => ['required', Rule::enum(CandidateProfileType::class)],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:40'],

            'student_profile' => ['required_if:profile_type,student,both', 'prohibited_if:profile_type,career', 'array'],
            'student_profile.school_name' => ['required_with:student_profile', 'string', 'max:255'],
            'student_profile.study_program' => ['required_with:student_profile', 'string', 'max:255'],
            'student_profile.student_status_valid_until' => ['nullable', 'date'],

            'career_profile' => ['required_if:profile_type,career,both', 'prohibited_if:profile_type,student', 'array'],
            'career_profile.current_title' => ['required_with:career_profile', 'string', 'max:255'],
            'career_profile.years_experience' => ['nullable', 'integer', 'min:0', 'max:50'],
            'career_profile.education_level' => ['nullable', 'string', 'max:255'],
            'career_profile.desired_workplace' => ['nullable', Rule::enum(Workplace::class)],
        ];
    }
}
