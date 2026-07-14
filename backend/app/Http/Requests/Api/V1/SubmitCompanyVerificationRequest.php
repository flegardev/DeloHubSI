<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SubmitCompanyVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');

        return $company instanceof Company && Gate::allows('update', $company);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Company $company */
        $company = $this->route('company');

        return [
            'registration_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('companies', 'registration_number')->ignore($company->id),
            ],
            'submission_note' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
