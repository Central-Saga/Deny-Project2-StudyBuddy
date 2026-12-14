<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'avatar' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:2048',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $head = (string) file_get_contents($value->getRealPath(), false, null, 0, 512);
                    if (preg_match('/(<\?php|<\?=|<script\b|<svg\b|^#!\/)/i', $head) === 1) {
                        $fail('Konten gambar mengandung skrip yang tidak diizinkan.');
                    }
                },
            ],
        ];
    }
}
