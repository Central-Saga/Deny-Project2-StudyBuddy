<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchBuddiesRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:255'],
            'course' => ['nullable', 'string', 'max:255'],
            'subject_ids' => ['nullable', 'array'],
            'subject_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('subjects', 'id')->where(fn ($query) => $query->whereNotNull('name')),
            ],
            'learning_styles' => ['nullable', 'array'],
            'learning_styles.*' => [
                'string',
                Rule::in(['Visual', 'Diskusi', 'Membaca Mandiri', 'Praktik Soal']),
            ],
            'day_of_week' => [
                'nullable',
                'integer',
                'between:0,6',
                'required_with:start_time,end_time',
            ],
            'start_time' => [
                'nullable',
                'date_format:H:i',
                'required_with:day_of_week,end_time',
            ],
            'end_time' => [
                'nullable',
                'date_format:H:i',
                'after:start_time',
                'required_with:day_of_week,start_time',
            ],
        ];
    }
}
