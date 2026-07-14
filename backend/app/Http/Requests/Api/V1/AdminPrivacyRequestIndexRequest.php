<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminPrivacyRequestIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::enum(PrivacyRequestType::class)],
            'status' => ['sometimes', Rule::enum(PrivacyRequestStatus::class)],
            'candidate_id' => ['sometimes', 'integer', 'min:1', Rule::exists(User::class, 'id')],
            'requested_from' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:requested_to'],
            'requested_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:requested_from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
