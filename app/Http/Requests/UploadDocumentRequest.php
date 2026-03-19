<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization handled via policies
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:pdf,docx,txt,md',
                'max:20480', // 20MB max
            ],
            'name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Only PDF, DOCX, TXT and Markdown files are supported.',
            'file.max'   => 'File size must not exceed 20MB.',
        ];
    }
}
