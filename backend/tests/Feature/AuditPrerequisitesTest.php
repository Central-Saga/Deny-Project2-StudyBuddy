<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditPrerequisitesTest extends TestCase
{
    use RefreshDatabase;

    private function repoRoot(): string
    {
        return dirname(base_path());
    }

    private function readAuditManifest(): string
    {
        $content = file_get_contents($this->repoRoot().DIRECTORY_SEPARATOR.'audit.yml');
        $this->assertIsString($content);
        $this->assertStringNotContainsString("\t", $content, 'audit.yml tidak boleh menggunakan karakter tab.');

        return $content;
    }

    /**
     * @return list<array{role: string, email: string}>
     */
    private function extractSeedAccountsFromManifest(string $yaml): array
    {
        preg_match_all('/-\s+role:\s*([^\r\n]+)\R\s+email:\s*([^\r\n]+)/', $yaml, $matches, PREG_SET_ORDER);

        $accounts = [];

        foreach ($matches as $match) {
            $accounts[] = [
                'role' => trim($match[1], " \t\"'"),
                'email' => trim($match[2], " \t\"'"),
            ];
        }

        return $accounts;
    }

    private function extractSeedPasswordFromEnvExample(): string
    {
        $content = file_get_contents(base_path('.env.example'));
        $this->assertIsString($content);

        preg_match('/^SEED_PASSWORD=(.+)$/m', $content, $matches);
        $this->assertArrayHasKey(1, $matches, 'SEED_PASSWORD harus didefinisikan di backend/.env.example.');

        return trim($matches[1], " \t\n\r\0\x0B\"'");
    }

    public function test_required_g0_audit_files_exist_and_manifest_references_valid_paths(): void
    {
        $root = $this->repoRoot();
        $manifestPath = $root.DIRECTORY_SEPARATOR.'audit.yml';
        $prdPath = $root.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'PRD.md';
        $auditDocPath = $root.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'AUDIT.md';
        $envExamplePath = base_path('.env.example');

        $this->assertFileExists($manifestPath);
        $this->assertFileExists($prdPath);
        $this->assertFileExists($auditDocPath);
        $this->assertFileExists($envExamplePath);

        $yaml = $this->readAuditManifest();

        $this->assertMatchesRegularExpression('/^standard:\s*496\s*$/m', $yaml);
        $this->assertMatchesRegularExpression('/^\s+password_env:\s*SEED_PASSWORD\s*$/m', $yaml);
        $this->assertMatchesRegularExpression('/^\s+login_endpoint:\s*\/api\/v1\/login\s*$/m', $yaml);

        foreach (['prd', 'audit'] as $docKey) {
            preg_match('/^\s+'.$docKey.':\s*([^\r\n]+)$/m', $yaml, $match);
            $this->assertArrayHasKey(1, $match, "audit.yml harus mendefinisikan paths.{$docKey}.");
            $relative = trim($match[1], " \t\"'");
            $this->assertFileExists($root.DIRECTORY_SEPARATOR.$relative);
        }

        $this->assertMatchesRegularExpression('/^\s+env_example:\s*backend\/\.env\.example\s*$/m', $yaml);

        $roles = array_column($this->extractSeedAccountsFromManifest($yaml), 'role');
        $this->assertContains('admin', $roles);
        $this->assertContains('user', $roles);
    }

    public function test_prd_contains_sequential_numbered_acceptance_criteria(): void
    {
        $prdPath = $this->repoRoot().DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'PRD.md';
        $content = file_get_contents($prdPath);

        $this->assertIsString($content);
        preg_match_all('/\bAC-(\d{2})\b/', $content, $matches);

        $numbers = array_values(array_unique(array_map('intval', $matches[1] ?? [])));
        sort($numbers);

        $this->assertGreaterThanOrEqual(10, count($numbers));
        $this->assertSame(range(1, count($numbers)), $numbers);
    }

    public function test_env_example_defines_non_empty_seed_password_matching_audit_docs(): void
    {
        $seedPassword = $this->extractSeedPasswordFromEnvExample();
        $this->assertNotSame('', $seedPassword);
        $this->assertGreaterThanOrEqual(8, strlen($seedPassword));

        $auditDoc = file_get_contents($this->repoRoot().DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'AUDIT.md');
        $this->assertIsString($auditDoc);
        $this->assertStringContainsString('SEED_PASSWORD', $auditDoc);

        $accounts = $this->extractSeedAccountsFromManifest($this->readAuditManifest());
        $this->assertGreaterThanOrEqual(2, count($accounts));

        foreach ($accounts as $account) {
            $this->assertStringContainsString($account['email'], $auditDoc);
            $this->assertStringContainsString($account['role'], $auditDoc);
        }
    }

    public function test_all_seeded_roles_can_login_after_idempotent_seeding(): void
    {
        $seedPassword = $this->extractSeedPasswordFromEnvExample();
        config()->set('seeding.seed_password', $seedPassword);
        config()->set('seeding.admin_password', $seedPassword);

        // Jalankan seeder 2x untuk memastikan idempoten.
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $accounts = $this->extractSeedAccountsFromManifest($this->readAuditManifest());
        $this->assertGreaterThanOrEqual(2, count($accounts));

        foreach ($accounts as $account) {
            $response = $this->postJson('/api/v1/login', [
                'email' => $account['email'],
                'password' => $seedPassword,
            ]);

            $cookieName = (string) config('sanctum.cookie_name', 'studybuddy_auth_token');

            $response
                ->assertOk()
                ->assertJsonPath('user.email', $account['email'])
                ->assertJsonPath('user.role', $account['role'])
                ->assertJsonMissingPath('access_token')
                ->assertCookie($cookieName);
        }
    }
}
