<?php

namespace App\Http\Requests\Admin;

use App\Services\AdminMaterialReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAdminMaterialReportsRequest extends FormRequest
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
            'status' => ['nullable', Rule::in(AdminMaterialReportService::STATUSES)],
        ];
    }
}
