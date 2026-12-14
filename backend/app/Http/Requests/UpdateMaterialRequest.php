<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UpdateMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'subject' => ['sometimes', 'required', 'string', 'max:100'],
            'file' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip,rar,txt,jpg,jpeg,png,webp',
                'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/x-rar-compressed,application/vnd.rar,text/plain,image/jpeg,image/png,image/webp',
                'max:10240',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $head = (string) file_get_contents($value->getRealPath(), false, null, 0, 512);
                    if (preg_match('/(<\?php|<\?=|<script\b|<svg\b|^#!\/)/i', $head) === 1) {
                        $fail('Konten berkas mengandung skrip yang tidak diizinkan.');
                    }
                },
            ],
        ];
    }
}
