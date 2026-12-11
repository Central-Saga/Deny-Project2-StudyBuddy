<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Meneruskan token Sanctum dari httpOnly cookie ke header Authorization
 * sebelum middleware auth:sanctum memverifikasi pengguna.
 */
class AttachAuthCookieMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->headers->has('Authorization')) {
            $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');
            $token = $request->cookie($cookieName);

            if (is_string($token) && trim($token) !== '') {
                $request->headers->set('Authorization', 'Bearer '.trim($token));
            }
        }

        return $next($request);
    }
}
