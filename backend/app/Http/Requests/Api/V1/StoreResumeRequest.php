<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreResumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $mimeTypes = implode(',', config('resumes.allowed_mime_types'));

        return [
            'file' => [
                'required',
                'file',
                'max:'.config('resumes.max_kilobytes'),
                'extensions:pdf,doc,docx',
                'mimetypes:'.$mimeTypes,
            ],
            'display_name' => ['nullable', 'string', 'max:120'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
