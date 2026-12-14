<?php

namespace App\Services;

use App\DTOs\AuditEventDTO;
use App\DTOs\LoginUserDTO;
use App\DTOs\RegisterUserDTO;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly ?AuditTrailService $auditTrail = null
    ) {}

    /**
     * @return array{user: User, token: string, expiration: int}
     */
    public function register(RegisterUserDTO $dto): array
    {
        $expiration = max(1, (int) config('sanctum.expiration', 1440));

        return DB::transaction(function () use ($dto, $expiration) {
            $user = User::create([
                'name' => $dto->name,
                'email' => $dto->email,
                'password' => Hash::make($dto->password),
                'last_active_at' => now(),
            ]);

            Profile::create([
                'user_id' => $user->id,
            ]);

            $token = $user
                ->createToken('auth_token', ['*'], now()->addMinutes($expiration))
                ->plainTextToken;

            $user->load([
                'profile',
                'userSubjects.subject',
                'availabilities',
            ]);

            $this->audit()->record(new AuditEventDTO(
                logName: 'auth',
                event: 'registered',
                description: 'Pengguna baru mendaftar akun.',
                subject: $user,
                causer: $user,
                properties: ['email' => $user->email, 'role' => $user->role],
            ));

            return [
                'user' => $user,
                'token' => $token,
                'expiration' => $expiration,
            ];
        });
    }

    /**
     * @return array{suspended: true}|array{suspended: false, user: User, token: string, expiration: int}
     */
    public function login(LoginUserDTO $dto): array
    {
        $user = User::where('email', $dto->email)->first();

        if (! $user || ! Hash::check($dto->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [
                    'Kredensial yang diberikan tidak cocok dengan catatan kami.',
                ],
            ]);
        }

        if ($user->isSuspended()) {
            return ['suspended' => true];
        }

        $expiration = max(1, (int) config('sanctum.expiration', 1440));

        return DB::transaction(function () use ($user, $expiration) {
            $user->update([
                'last_active_at' => now(),
            ]);

            $token = $user
                ->createToken('auth_token', ['*'], now()->addMinutes($expiration))
                ->plainTextToken;

            $user->load([
                'profile',
                'userSubjects.subject',
                'availabilities',
            ]);

            $this->audit()->record(new AuditEventDTO(
                logName: 'auth',
                event: 'logged_in',
                description: 'Pengguna berhasil masuk ke sistem.',
                subject: $user,
                causer: $user,
                properties: ['email' => $user->email, 'role' => $user->role],
            ));

            return [
                'suspended' => false,
                'user' => $user,
                'token' => $token,
                'expiration' => $expiration,
            ];
        });
    }

    public function loadProfile(User $user): User
    {
        $user->load([
            'profile',
            'userSubjects.subject',
            'availabilities',
        ]);

        return $user;
    }

    public function logout(?User $user): void
    {
        $user?->currentAccessToken()?->delete();

        if ($user !== null) {
            $this->audit()->record(new AuditEventDTO(
                logName: 'auth',
                event: 'logged_out',
                description: 'Pengguna keluar dari sistem.',
                subject: $user,
                causer: $user,
                properties: ['email' => $user->email],
            ));
        }
    }

    private function audit(): AuditTrailService
    {
        return $this->auditTrail ?? app(AuditTrailService::class);
    }
}
