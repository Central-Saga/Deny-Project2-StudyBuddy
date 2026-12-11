<?php

namespace App\Services;

use App\DTOs\AdminUserFilterDTO;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AdminUserService
{
    public function list(AdminUserFilterDTO $filters): LengthAwarePaginator
    {
        return User::query()
            ->where('role', User::ROLE_USER)
            ->with([
                'profile',
                'userSubjects.subject',
                'availabilities',
            ])
            ->when(
                $filters->status !== null,
                fn ($query) => $query->where('account_status', $filters->status)
            )
            ->when(
                $filters->search !== null,
                function ($query) use ($filters) {
                    $search = $filters->search;

                    $query->where(function ($subQuery) use ($search) {
                        $subQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                }
            )
            ->latest()
            ->paginate($filters->perPage);
    }

    public function loadDetail(User $user): User
    {
        $user->load([
            'profile',
            'userSubjects.subject',
            'availabilities',
        ]);

        return $user;
    }

    public function updateStatus(User $user, string $accountStatus): User
    {
        DB::transaction(function () use ($user, $accountStatus) {
            $user->account_status = $accountStatus;
            $user->save();

            if ($user->account_status === User::STATUS_SUSPENDED) {
                $user->tokens()->delete();
            }
        });

        return $this->loadDetail($user);
    }
}
