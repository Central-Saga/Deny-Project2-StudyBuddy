<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTutoringRequestStatusRequest extends FormRequest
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
            'status' => ['required', Rule::in(['accepted', 'rejected', 'completed', 'cancelled'])],
            'scheduled_at' => ['required_if:status,accepted', 'nullable', 'date', 'after:now'],
            'duration_minutes' => ['required_if:status,accepted', 'nullable', 'integer', 'min:30', 'max:240'],
            'session_format' => ['required_if:status,accepted', 'nullable', Rule::in(['online', 'offline'])],
            'meeting_link' => ['nullable', 'url', 'max:1000'],
            'location' => ['nullable', 'string', 'max:500'],
            'session_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
