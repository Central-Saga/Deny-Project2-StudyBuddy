<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EnvironmentConfigAuditTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function extractConfigEnvKeys(): array
    {
        $keys = [];
        $configFiles = File::glob(config_path('*.php')) ?: [];

        foreach ($configFiles as $file) {
            $content = (string) File::get($file);
            if (preg_match_all('/\benv\(\s*[\'"]([A-Z0-9_]+)[\'"]/', $content, $matches) > 0) {
                foreach ($matches[1] as $key) {
                    $keys[$key] = true;
                }
            }
        }

        $result = array_keys($keys);
        sort($result);

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function parseEnvTemplate(string $path): array
    {
        $content = (string) File::get($path);
        $entries = [];

        foreach (preg_split('/\r?\n/', $content) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (preg_match('/^([A-Z0-9_]+)=(.*)$/', $trimmed, $match) === 1) {
                $entries[$match[1]] = trim($match[2], " \t\"'");
            }
        }

        return $entries;
    }

    public function test_backend_env_example_covers_100_percent_of_config_env_keys(): void
    {
        $configKeys = $this->extractConfigEnvKeys();
        $envEntries = $this->parseEnvTemplate(base_path('.env.example'));
        $missing = array_values(array_diff($configKeys, array_keys($envEntries)));

        $this->assertGreaterThanOrEqual(100, count($configKeys));
        $this->assertSame([], $missing, 'Key config/*.php belum ada di backend/.env.example: '.implode(', ', $missing));

        foreach ([
            'AWS_ENDPOINT',
            'AWS_URL',
            'CACHE_STORAGE_DISK',
            'DB_CACHE_CONNECTION',
            'DB_CACHE_LOCK_CONNECTION',
            'DB_CACHE_LOCK_TABLE',
            'DB_QUEUE_CONNECTION',
            'TRUSTED_PROXIES',
            'ACTIVITYLOG_ENABLED',
            'SIGNED_URL_TTL_MINUTES',
        ] as $criticalKey) {
            $this->assertArrayHasKey($criticalKey, $envEntries);
        }
    }

    public function test_per_environment_templates_exist_cover_all_keys_and_enforce_safe_production_defaults(): void
    {
        $configKeys = $this->extractConfigEnvKeys();
        $templates = [
            'development' => base_path('.env.development.example'),
            'staging' => base_path('.env.staging.example'),
            'production' => base_path('.env.production.example'),
        ];

        foreach ($templates as $envName => $path) {
            $this->assertFileExists($path);
            $entries = $this->parseEnvTemplate($path);
            $missing = array_values(array_diff($configKeys, array_keys($entries)));

            $this->assertSame(
                [],
                $missing,
                "Template {$envName} kekurangan key: ".implode(', ', $missing)
            );
            $this->assertStringNotContainsString('base64:', $entries['APP_KEY'] ?? '');

            if (in_array($envName, ['staging', 'production'], true)) {
                $this->assertSame($envName, $entries['APP_ENV'] ?? null);
                $this->assertSame('false', $entries['APP_DEBUG'] ?? null);
                $this->assertSame('json', $entries['LOG_CHANNEL'] ?? null);
                $this->assertSame('true', $entries['SESSION_SECURE_COOKIE'] ?? null);
                $this->assertSame('true', $entries['SESSION_HTTP_ONLY'] ?? null);
                $this->assertSame('true', $entries['ACTIVITYLOG_ENABLED'] ?? null);
                $this->assertStringStartsWith('https://', $entries['APP_URL'] ?? '');
                $this->assertStringStartsWith('https://', $entries['FRONTEND_URL'] ?? '');
            }
        }
    }

    public function test_gitignore_blocks_real_env_files_and_no_env_calls_exist_outside_config(): void
    {
        $backendGitignore = (string) File::get(base_path('.gitignore'));
        $this->assertStringContainsString('.env', $backendGitignore);
        $this->assertStringContainsString('.env.staging', $backendGitignore);
        $this->assertStringContainsString('.env.production', $backendGitignore);
        $this->assertStringContainsString('!.env.*.example', $backendGitignore);

        $rootGitignorePath = dirname(base_path()).DIRECTORY_SEPARATOR.'.gitignore';
        if (File::exists($rootGitignorePath)) {
            $rootGitignore = (string) File::get($rootGitignorePath);
            $this->assertStringContainsString('.env.staging', $rootGitignore);
            $this->assertStringContainsString('.env.production', $rootGitignore);
            $this->assertStringContainsString('!.env.*.example', $rootGitignore);
        }

        $violations = [];
        $targets = array_merge(
            File::allFiles(app_path()),
            File::allFiles(base_path('routes'))
        );

        foreach ($targets as $file) {
            $content = (string) File::get($file->getPathname());
            if (preg_match('/(?<![A-Za-z0-9_>])env\s*\(/', $content) === 1) {
                $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }

        $bootstrapApp = (string) File::get(base_path('bootstrap/app.php'));
        if (preg_match('/(?<![A-Za-z0-9_>])env\s*\(/', $bootstrapApp) === 1) {
            $violations[] = 'bootstrap/app.php';
        }

        $this->assertSame([], $violations, 'Ditemukan pemanggilan env() di luar config/: '.implode(', ', $violations));
    }
}
