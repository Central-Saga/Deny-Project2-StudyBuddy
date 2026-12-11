<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class AuthCookieAndSecurityHeadersAuditTest extends TestCase
{
    use RefreshDatabase;

    private function findCookie(array $cookies, string $name): ?Cookie
    {
        foreach ($cookies as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }

    public function test_sanctum_expiration_is_configured_to_positive_integer(): void
    {
        $expiration = config('sanctum.expiration');

        $this->assertIsInt($expiration);
        $this->assertGreaterThan(0, $expiration);
    }

    public function test_login_sets_secure_httponly_cookie_without_leaking_token_in_body(): void
    {
        $user = User::factory()->create([
            'email' => 'cookie-user@example.com',
            'password' => 'SecretPass123!',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'SecretPass123!',
        ]);

        $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');

        $response
            ->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonMissingPath('access_token')
            ->assertJsonMissingPath('token')
            ->assertCookie($cookieName);

        $cookie = $this->findCookie($response->headers->getCookies(), $cookieName);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertSame('/', $cookie->getPath());
        $this->assertGreaterThan(0, $cookie->getMaxAge());
        $this->assertNotSame('', (string) $cookie->getValue());
    }

    public function test_httponly_cookie_authenticates_me_and_is_revoked_on_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'session-flow@example.com',
            'password' => 'SecretPass123!',
        ]);
        $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');

        $loginResponse = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'SecretPass123!',
        ]);
        $loginResponse->assertOk();

        $cookie = $this->findCookie($loginResponse->headers->getCookies(), $cookieName);
        $this->assertNotNull($cookie);
        $tokenValue = (string) $cookie->getValue();

        $meResponse = $this
            ->withCredentials()
            ->withUnencryptedCookie($cookieName, $tokenValue)
            ->getJson('/api/v1/me');

        $meResponse
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', $user->email);

        $logoutResponse = $this
            ->withCredentials()
            ->withUnencryptedCookie($cookieName, $tokenValue)
            ->postJson('/api/v1/logout');

        $logoutResponse->assertOk();

        $expiredCookie = $this->findCookie($logoutResponse->headers->getCookies(), $cookieName);
        $this->assertNotNull($expiredCookie);
        $this->assertTrue($expiredCookie->isHttpOnly());
        $this->assertLessThanOrEqual(0, $expiredCookie->getMaxAge());

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Reset guard cache lalu pastikan cookie yang sudah logout ditolak 401.
        auth()->forgetGuards();
        $this->withCredentials()
            ->withUnencryptedCookie($cookieName, $tokenValue)
            ->getJson('/api/v1/me')
            ->assertStatus(401);
    }

    public function test_expired_sanctum_cookie_token_is_rejected_with_401(): void
    {
        $user = User::factory()->create([
            'email' => 'expiry-user@example.com',
            'password' => 'SecretPass123!',
        ]);
        $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');
        $expirationMinutes = (int) config('sanctum.expiration', 1440);

        $loginResponse = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'SecretPass123!',
        ]);
        $loginResponse->assertOk();

        $cookie = $this->findCookie($loginResponse->headers->getCookies(), $cookieName);
        $this->assertNotNull($cookie);
        $tokenValue = (string) $cookie->getValue();

        try {
            Carbon::setTestNow(now()->addMinutes($expirationMinutes + 5));
            auth()->forgetGuards();

            $this->withCredentials()
                ->withUnencryptedCookie($cookieName, $tokenValue)
                ->getJson('/api/v1/me')
                ->assertStatus(401);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_security_headers_are_present_on_health_and_api_responses(): void
    {
        $healthResponse = $this->get('/up');
        $healthResponse
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $apiResponse = $this->getJson('/api/v1/me');
        $apiResponse
            ->assertStatus(401)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
