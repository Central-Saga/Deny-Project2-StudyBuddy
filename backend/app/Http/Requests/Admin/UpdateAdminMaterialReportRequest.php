<?php

namespace App\Http\Requests\Admin;

use App\Services\AdminMaterialReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminMaterialReportRequest extends FormRequest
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
            'status' => [
                'required',
                Rule::in(AdminMaterialReportService::STATUSES),
            ],
            'resolution_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
