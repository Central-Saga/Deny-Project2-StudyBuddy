<?php

namespace App\Services;

use App\DTOs\AdminUserFilterDTO;
use App\DTOs\AuditEventDTO;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminUserService
{
    public function __construct(
        private readonly ?AuditTrailService $auditTrail = null
    ) {}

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
        $previousStatus = $user->account_status;

        DB::transaction(function () use ($user, $accountStatus) {
            $user->account_status = $accountStatus;
            $user->save();

            if ($user->account_status === User::STATUS_SUSPENDED) {
                $user->tokens()->delete();
            }
        });

        $actor = Auth::user();
        ($this->auditTrail ?? app(AuditTrailService::class))->record(new AuditEventDTO(
            logName: 'admin',
            event: 'user_status_updated',
            description: 'Admin memperbarui status akun pengguna.',
            subject: $user,
            causer: $actor instanceof User ? $actor : null,
            properties: [
                'previous_status' => $previousStatus,
                'new_status' => $accountStatus,
            ],
        ));

        return $this->loadDetail($user);
    }
}
