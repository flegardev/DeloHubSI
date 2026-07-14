<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\AlertFrequency;
use App\Enums\JobType;
use App\Enums\Workplace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJobAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'keywords' => $this->normalizedKeywords(),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'job_type' => ['nullable', Rule::enum(JobType::class)],
            'workplace' => ['nullable', Rule::enum(Workplace::class)],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'frequency' => ['required', Rule::enum(AlertFrequency::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function normalizedKeywords(): ?string
    {
        $keywords = trim((string) $this->input('keywords'));

        return $keywords === '' ? null : $keywords;
    }
}
