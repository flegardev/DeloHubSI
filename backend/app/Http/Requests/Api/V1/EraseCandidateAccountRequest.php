<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EraseCandidateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password'],
            'confirmation' => [
                'required',
                'string',
                Rule::in([(string) config('privacy.erasure_confirmation')]),
            ],
            'acknowledge_retained_history' => ['required', 'accepted'],
        ];
    }
}
