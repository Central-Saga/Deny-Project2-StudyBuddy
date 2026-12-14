<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SecurityHeadersAuditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertAllSecurityHeaders(TestResponse $response): void
    {
        $response
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', SecurityHeadersMiddleware::PERMISSIONS_POLICY)
            ->assertHeaderMissing('X-Powered-By');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertNotSame('', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-inline'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
    }

    public function test_health_and_api_responses_include_all_six_security_headers_without_x_powered_by(): void
    {
        $health = $this->get('/up')->assertOk();
        $this->assertAllSecurityHeaders($health);

        $unauth = $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertAllSecurityHeaders($unauth);

        $notFound = $this->getJson('/api/v1/rute-tidak-ada-218')->assertNotFound();
        $this->assertAllSecurityHeaders($notFound);

        $user = User::factory()->create();
        $user->account_status = User::STATUS_ACTIVE;
        $user->save();

        $subjects = $this->actingAs($user, 'sanctum')->getJson('/api/v1/subjects')->assertOk();
        $this->assertAllSecurityHeaders($subjects);
    }

    public function test_docker_runtime_disables_php_expose_php_header(): void
    {
        $securityIniPath = base_path('docker/php/security.ini');
        $dockerfilePath = base_path('Dockerfile');
        $startScriptPath = base_path('docker/start.sh');

        $this->assertFileExists($securityIniPath);
        $this->assertStringContainsString('expose_php = Off', (string) file_get_contents($securityIniPath));

        $dockerfile = (string) file_get_contents($dockerfilePath);
        $this->assertStringContainsString('99-security.ini', $dockerfile);
        $this->assertStringContainsString('expose_php=0', $dockerfile);

        $startScript = (string) file_get_contents($startScriptPath);
        $this->assertStringContainsString('expose_php=0', $startScript);
    }
}
