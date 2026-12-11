<?php

namespace App\Http\Controllers\Api;

use App\DTOs\LoginUserDTO;
use App\DTOs\RegisterUserDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register(
            RegisterUserDTO::fromArray($request->validated())
        );

        return response()->json([
            'message' => 'Registrasi berhasil',
            'user' => new UserResource($result['user']),
        ], 201)->withCookie(
            $this->makeAuthCookie($result['token'], $result['expiration'], $request)
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            LoginUserDTO::fromArray($request->validated())
        );

        if ($result['suspended']) {
            return response()->json([
                'message' => 'Akun Anda sedang ditangguhkan.',
            ], 403);
        }

        return response()->json([
            'message' => 'Login berhasil',
            'user' => new UserResource($result['user']),
        ])->withCookie(
            $this->makeAuthCookie($result['token'], $result['expiration'], $request)
        );
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->authService->loadProfile($request->user());

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'message' => 'Berhasil logout',
        ])->withCookie($this->makeExpiredAuthCookie($request));
    }

    private function makeAuthCookie(string $token, int $minutes, Request $request): SymfonyCookie
    {
        return Cookie::make(
            (string) config('sanctum.cookie_name', 'studybuddy_auth_token'),
            $token,
            $minutes,
            '/',
            config('session.domain'),
            (bool) config('session.secure', false) || $request->isSecure(),
            true,
            false,
            (string) config('session.same_site', 'lax')
        );
    }

    private function makeExpiredAuthCookie(Request $request): SymfonyCookie
    {
        return $this->makeAuthCookie('', -60, $request);
    }
}
