<?php

namespace App\Http\Requests;

use App\Models\StudyGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', StudyGroup::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'subject_id' => [
                'required',
                Rule::exists('subjects', 'id')->where(fn ($query) => $query->whereNotNull('name')),
            ],
            'description' => ['nullable', 'string'],
            'max_members' => ['required', 'integer', 'min:2', 'max:100'],
            'is_private' => ['boolean'],
        ];
    }
}
