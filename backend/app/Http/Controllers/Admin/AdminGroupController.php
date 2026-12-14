<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexAdminGroupsRequest;
use App\Models\StudyGroup;
use App\Services\AdminGroupService;
use Illuminate\Http\JsonResponse;

class AdminGroupController extends Controller
{
    public function __construct(
        private readonly AdminGroupService $service
    ) {}

    /**
     * Menampilkan seluruh study group untuk monitoring admin.
     */
    public function index(IndexAdminGroupsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json([
            'message' => 'Daftar study group berhasil diambil.',
            'data' => $this->service->list(
                $validated['search'] ?? null,
                $validated['privacy'] ?? null
            ),
        ]);
    }

    /**
     * Menampilkan detail study group untuk monitoring admin.
     */
    public function show(StudyGroup $group): JsonResponse
    {
        return response()->json([
            'message' => 'Detail study group berhasil diambil.',
            'data' => $this->service->detail($group),
        ]);
    }
}
