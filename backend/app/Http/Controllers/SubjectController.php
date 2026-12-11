<?php

namespace App\Http\Controllers;

use App\Services\SubjectService;
use Illuminate\Http\JsonResponse;

class SubjectController extends Controller
{
    public function __construct(
        private readonly SubjectService $subjectService
    ) {}

    public function index(): JsonResponse
    {
        return response()->json($this->subjectService->list());
    }
}
