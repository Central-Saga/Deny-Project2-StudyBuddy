<?php

namespace App\Http\Controllers\Admin;

use App\DTOs\AdminUserFilterDTO;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly AdminUserService $adminUserService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in([User::STATUS_ACTIVE, User::STATUS_SUSPENDED])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $paginator = $this->adminUserService->list(AdminUserFilterDTO::fromArray($validated));

        return response()->json([
            'message' => 'Daftar user berhasil diambil.',
            'data' => UserResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        if ($user->role !== User::ROLE_USER) {
            return response()->json([
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $loadedUser = $this->adminUserService->loadDetail($user);

        return response()->json([
            'message' => 'Detail user berhasil diambil.',
            'data' => (new UserResource($loadedUser))->resolve($request),
        ]);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        if ($user->role !== User::ROLE_USER) {
            return response()->json([
                'message' => 'Status akun administrator tidak dapat diubah melalui endpoint ini.',
            ], 403);
        }

        $validated = $request->validate([
            'account_status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_SUSPENDED])],
        ]);

        $updatedUser = $this->adminUserService->updateStatus($user, (string) $validated['account_status']);

        return response()->json([
            'message' => $updatedUser->account_status === User::STATUS_ACTIVE
                ? 'Akun user berhasil diaktifkan.'
                : 'Akun user berhasil ditangguhkan.',
            'data' => (new UserResource($updatedUser))->resolve($request),
        ]);
    }
}
