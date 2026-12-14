<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(
            'update',
            $this->route('group')
        ) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],

            'subject_id' => [
                'sometimes',
                'required',
                Rule::exists('subjects', 'id')->where(fn ($query) => $query->whereNotNull('name')),
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'max_members' => [
                'sometimes',
                'required',
                'integer',
                'min:2',
                'max:100',
            ],

            'is_private' => [
                'sometimes',
                'boolean',
            ],
        ];
    }
}
