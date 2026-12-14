<?php

namespace App\Http\Requests;

use App\Services\Quiz\QuizQuestionService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateQuizRequest extends FormRequest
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
        return QuizQuestionService::validationRules(false);
    }
}
