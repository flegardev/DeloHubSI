<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\JobType;
use App\Enums\Workplace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicJobIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => [
                'required_with:min_compensation,max_compensation,seniority,contract',
                'required_if:sort,compensation',
                'nullable',
                Rule::enum(JobType::class),
            ],
            'search' => ['sometimes', 'string', 'max:100'],
            'location' => ['sometimes', 'string', 'max:120'],
            'workplace' => ['sometimes', Rule::enum(Workplace::class)],
            'category' => ['sometimes', 'string', 'max:120'],
            'skill' => ['sometimes', 'string', 'max:120'],
            'featured' => ['sometimes', 'boolean'],
            'published_after' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:published_before'],
            'published_before' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:published_after'],
            'min_compensation' => ['sometimes', 'numeric', 'min:0'],
            'max_compensation' => ['sometimes', 'numeric', 'min:0', 'gte:min_compensation'],
            'seniority' => [
                'sometimes',
                'prohibited_unless:type,career',
                Rule::in(['entry', 'mid', 'senior', 'lead']),
            ],
            'contract' => [
                'sometimes',
                'prohibited_unless:type,career',
                Rule::in(['permanent', 'fixed_term']),
            ],
            'sort' => ['sometimes', Rule::in(['relevance', 'date', 'compensation'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
