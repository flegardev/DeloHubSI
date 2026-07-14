<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\AlertFrequency;
use App\Enums\JobType;
use App\Enums\Workplace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('name')) {
            $normalized['name'] = trim((string) $this->input('name'));
        }

        if ($this->has('keywords')) {
            $keywords = trim((string) $this->input('keywords'));
            $normalized['keywords'] = $keywords === '' ? null : $keywords;
        }

        $this->merge($normalized);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'keywords' => ['sometimes', 'nullable', 'string', 'max:255'],
            'job_type' => ['sometimes', 'nullable', Rule::enum(JobType::class)],
            'workplace' => ['sometimes', 'nullable', Rule::enum(Workplace::class)],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'location_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
            'frequency' => ['sometimes', Rule::enum(AlertFrequency::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
