<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadmeOnboardingAuditTest extends TestCase
{
    use RefreshDatabase;

    private function repoRoot(): string
    {
        return dirname(base_path());
    }

    public function test_readme_exists_with_complete_from_scratch_onboarding_and_operability_sections(): void
    {
        $readmePath = $this->repoRoot().DIRECTORY_SEPARATOR.'README.md';
        $this->assertFileExists($readmePath);

        $lines = file($readmePath, FILE_IGNORE_NEW_LINES) ?: [];
        $content = file_get_contents($readmePath) ?: '';

        $this->assertGreaterThan(150, count($lines), 'README.md must provide full onboarding instructions.');
        $this->assertStringContainsString('Prasyarat', $content);
        $this->assertStringContainsString('docker compose up -d --build', $content);
        $this->assertStringContainsString('php artisan migrate --seed', $content);
        $this->assertStringContainsString('/up', $content);
        $this->assertStringContainsString('/api/v1/login', $content);
        $this->assertStringContainsString('/api/v1/me', $content);
        $this->assertStringContainsString('studybuddy_auth_token', $content);
        $this->assertStringContainsString('SEED_PASSWORD', $content);
        $this->assertStringContainsString('php artisan test', $content);
        $this->assertStringContainsString('npm test', $content);
        $this->assertStringContainsString('pg_dump', $content);
        $this->assertStringContainsString('psql', $content);
        $this->assertStringContainsString('Troubleshooting', $content);
    }

    public function test_readme_references_real_repository_files_and_matches_audit_docs(): void
    {
        $root = $this->repoRoot();
        $readme = file_get_contents($root.DIRECTORY_SEPARATOR.'README.md') ?: '';
        $auditDoc = file_get_contents($root.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'AUDIT.md') ?: '';
        $envExample = file_get_contents($root.DIRECTORY_SEPARATOR.'.env.example') ?: '';

        $requiredRootFiles = [
            'docker-compose.yml',
            '.env.example',
            'docs/AUDIT.md',
            'docs/PRD.md',
            'audit.yml',
        ];

        foreach ($requiredRootFiles as $relPath) {
            $this->assertFileExists($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath));
            $this->assertStringContainsString($relPath, $readme);
        }

        $this->assertFileExists(base_path('.env.example'));
        $this->assertStringContainsString('backend/.env.example', $readme);

        foreach (['admin@studybuddy.test', 'budi@example.com', 'StudyBuddySeed123!'] as $sharedToken) {
            $this->assertStringContainsString($sharedToken, $readme);
            $this->assertStringContainsString($sharedToken, $auditDoc);
        }

        $this->assertStringContainsString('SEED_PASSWORD=StudyBuddySeed123!', $envExample);
    }

    public function test_readme_documented_credentials_login_and_authenticate_me_via_httponly_cookie(): void
    {
        $this->seed(DatabaseSeeder::class);

        $envExample = file_get_contents($this->repoRoot().DIRECTORY_SEPARATOR.'.env.example') ?: '';
        preg_match('/^SEED_PASSWORD=(.+)$/m', $envExample, $matches);
        $seedPassword = trim($matches[1] ?? '');

        $this->assertNotSame('', $seedPassword);

        $accounts = [
            ['email' => 'admin@studybuddy.test', 'role' => 'admin'],
            ['email' => 'budi@example.com', 'role' => 'user'],
        ];

        $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');

        foreach ($accounts as $account) {
            $loginResponse = $this->postJson('/api/v1/login', [
                'email' => $account['email'],
                'password' => $seedPassword,
            ]);

            $loginResponse->assertOk()
                ->assertJsonPath('user.email', $account['email'])
                ->assertJsonPath('user.role', $account['role'])
                ->assertJsonMissingPath('access_token')
                ->assertCookie($cookieName);

            $cookie = collect($loginResponse->headers->getCookies())
                ->first(fn ($item) => $item->getName() === $cookieName);

            $this->assertNotNull($cookie);
            $this->assertTrue($cookie->isHttpOnly());

            app('auth')->forgetGuards();

            $this->withCredentials()
                ->withUnencryptedCookie($cookieName, (string) $cookie->getValue())
                ->getJson('/api/v1/me')
                ->assertOk()
                ->assertJsonPath('user.email', $account['email'])
                ->assertJsonPath('user.role', $account['role']);
        }
    }
}
