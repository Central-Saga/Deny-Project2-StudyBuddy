<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class AuthController extends Controller
{
    public function register(
        RegisterRequest $request
    ): JsonResponse {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make(
                $validated['password']
            ),
            'last_active_at' => now(),
        ]);

        /*
         * role dan account_status tidak perlu
         * diisi di sini karena database sudah
         * memiliki default:
         *
         * role = user
         * account_status = active
         */

        Profile::create([
            'user_id' => $user->id,
        ]);

        $expiration = max(1, (int) config('sanctum.expiration', 1440));
        $token = $user
            ->createToken('auth_token', ['*'], now()->addMinutes($expiration))
            ->plainTextToken;

        $user->load([
            'profile',
            'userSubjects.subject',
            'availabilities',
        ]);

        return response()->json([
            'message' => 'Registrasi berhasil',
            'user' => new UserResource($user),
        ], 201)->withCookie($this->makeAuthCookie($token, $expiration, $request));
    }

    public function login(
        LoginRequest $request
    ): JsonResponse {
        $validated = $request->validated();

        $user = User::where(
            'email',
            $validated['email']
        )->first();

        if (
            ! $user ||
            ! Hash::check(
                $validated['password'],
                $user->password
            )
        ) {
            throw ValidationException::withMessages([
                'email' => [
                    'Kredensial yang diberikan tidak cocok dengan catatan kami.',
                ],
            ]);
        }

        /*
         * Akun yang ditangguhkan tidak
         * diperbolehkan membuat token baru.
         */
        if ($user->isSuspended()) {
            return response()->json([
                'message' => 'Akun Anda sedang ditangguhkan.',
            ], 403);
        }

        /*
         * Update aktivitas terakhir.
         * Digunakan sebagai tie-breaker
         * pada pencarian Study Buddy.
         */
        $user->update([
            'last_active_at' => now(),
        ]);

        $expiration = max(1, (int) config('sanctum.expiration', 1440));
        $token = $user
            ->createToken('auth_token', ['*'], now()->addMinutes($expiration))
            ->plainTextToken;

        $user->load([
            'profile',
            'userSubjects.subject',
            'availabilities',
        ]);

        return response()->json([
            'message' => 'Login berhasil',
            'user' => new UserResource($user),
        ])->withCookie($this->makeAuthCookie($token, $expiration, $request));
    }

    public function me(
        Request $request
    ): JsonResponse {
        $user = $request->user();

        $user->load([
            'profile',
            'userSubjects.subject',
            'availabilities',
        ]);

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    public function logout(
        Request $request
    ): JsonResponse {
        $request
            ->user()
            ?->currentAccessToken()
            ?->delete();

        return response()->json([
            'message' => 'Berhasil logout',
        ])->withCookie($this->makeExpiredAuthCookie($request));
    }

    private function makeAuthCookie(
        string $token,
        int $minutes,
        Request $request
    ): SymfonyCookie {
        $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');
        $secure = (bool) config('session.secure', false) || $request->isSecure();
        $sameSite = (string) config('session.same_site', 'lax');

        return Cookie::make(
            $cookieName,
            $token,
            $minutes,
            '/',
            config('session.domain'),
            $secure,
            true,
            false,
            $sameSite
        );
    }

    private function makeExpiredAuthCookie(Request $request): SymfonyCookie
    {
        $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');
        $secure = (bool) config('session.secure', false) || $request->isSecure();
        $sameSite = (string) config('session.same_site', 'lax');

        return Cookie::make(
            $cookieName,
            '',
            -60,
            '/',
            config('session.domain'),
            $secure,
            true,
            false,
            $sameSite
        );
    }
}
