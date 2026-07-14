<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ReportCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'target_type' => ['required', Rule::in(['job', 'company', 'application'])],
            'target_id' => ['required', 'integer', 'min:1'],
            'category' => ['required', Rule::enum(ReportCategory::class)],
            'details' => ['required', 'string', 'min:20', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('details')) {
            $this->merge(['details' => trim((string) $this->input('details'))]);
        }
    }
}
