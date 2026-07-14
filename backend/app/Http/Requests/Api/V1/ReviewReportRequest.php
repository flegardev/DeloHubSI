<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                Rule::in([
                    ReportStatus::Reviewing->value,
                    ReportStatus::Resolved->value,
                    ReportStatus::Dismissed->value,
                ]),
            ],
            'resolution_note' => [
                Rule::requiredIf(fn (): bool => in_array($this->input('status'), [
                    ReportStatus::Resolved->value,
                    ReportStatus::Dismissed->value,
                ], true)),
                'nullable',
                'string',
                'min:10',
                'max:2000',
            ],
        ];
    }
}
