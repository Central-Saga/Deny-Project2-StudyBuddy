<?php

namespace App\Http\Controllers\Admin;

use App\DTOs\AdminUserFilterDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexAdminUsersRequest;
use App\Http\Requests\Admin\UpdateAdminUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly AdminUserService $adminUserService
    ) {}

    public function index(IndexAdminUsersRequest $request): JsonResponse
    {
        $validated = $request->validated();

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

    public function updateStatus(UpdateAdminUserStatusRequest $request, User $user): JsonResponse
    {
        if ($user->role !== User::ROLE_USER) {
            return response()->json([
                'message' => 'Status akun administrator tidak dapat diubah melalui endpoint ini.',
            ], 403);
        }

        $validated = $request->validated();

        $updatedUser = $this->adminUserService->updateStatus($user, (string) $validated['account_status']);

        return response()->json([
            'message' => $updatedUser->account_status === User::STATUS_ACTIVE
                ? 'Akun user berhasil diaktifkan.'
                : 'Akun user berhasil ditangguhkan.',
            'data' => (new UserResource($updatedUser))->resolve($request),
        ]);
    }
}
