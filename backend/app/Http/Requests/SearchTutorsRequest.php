<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchTutorsRequest extends FormRequest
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
            'subject_id' => [
                'nullable',
                'integer',
                Rule::exists('subjects', 'id')->where(fn ($query) => $query->whereNotNull('name')),
            ],
            'format' => ['nullable', Rule::in(['online', 'offline'])],
            'day_of_week' => ['nullable', 'integer', 'min:0', 'max:6', 'required_with:time'],
            'time' => ['nullable', 'date_format:H:i'],
        ];
    }
}
