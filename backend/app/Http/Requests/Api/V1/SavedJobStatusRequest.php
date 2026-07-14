<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SavedJobStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'job_ids' => ['required', 'array', 'max:50'],
            'job_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
