<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContainerAndReleaseReadinessAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_backend_dockerfile_is_multi_stage_non_root_with_security_ini_and_healthcheck(): void
    {
        $dockerfile = (string) File::get(base_path('Dockerfile'));

        preg_match_all('/^FROM\s+.+\s+AS\s+\S+/mi', $dockerfile, $stages);
        $this->assertGreaterThanOrEqual(2, count($stages[0]), 'backend/Dockerfile wajib multi-stage (>= 2 FROM ... AS ...).');
        $this->assertStringContainsString('99-security.ini', $dockerfile);
        $this->assertStringContainsString('expose_php=0', $dockerfile);
        $this->assertMatchesRegularExpression('/^USER\s+(?!root\b|0\b)\S+/m', $dockerfile);
        $this->assertStringContainsString('HEALTHCHECK', $dockerfile);

        $dockerignorePath = base_path('.dockerignore');
        $this->assertFileExists($dockerignorePath);
        $dockerignore = (string) File::get($dockerignorePath);
        $this->assertStringContainsString('.env', $dockerignore);
        $this->assertStringContainsString('.git', $dockerignore);

        $frontendDockerfilePath = dirname(base_path()).DIRECTORY_SEPARATOR.'frontend'.DIRECTORY_SEPARATOR.'Dockerfile';
        if (File::exists($frontendDockerfilePath)) {
            $feDockerfile = (string) File::get($frontendDockerfilePath);
            preg_match_all('/^FROM\s+.+\s+AS\s+\S+/mi', $feDockerfile, $feStages);
            $this->assertGreaterThanOrEqual(2, count($feStages[0]), 'frontend/Dockerfile wajib multi-stage.');
            $this->assertMatchesRegularExpression('/^USER\s+(?!root\b|0\b)\S+/m', $feDockerfile);
        }
    }

    public function test_entrypoint_runs_storage_link_without_boot_migrations_and_keeps_expose_php_disabled(): void
    {
        $startScriptPath = base_path('docker/start.sh');
        $this->assertFileExists($startScriptPath);

        $startScript = (string) File::get($startScriptPath);
        $this->assertStringContainsString('storage:link', $startScript);
        $this->assertStringContainsString('storage/app/public', $startScript);
        $this->assertStringContainsString('storage/app/private', $startScript);
        $this->assertStringContainsString('expose_php=0', $startScript);
        $this->assertDoesNotMatchRegularExpression('/artisan\s+migrate\b/i', $startScript);
    }

    public function test_release_job_script_and_compose_define_isolated_migration_step(): void
    {
        $releaseScriptPath = base_path('docker/release.sh');
        $this->assertFileExists($releaseScriptPath);

        $releaseScript = (string) File::get($releaseScriptPath);
        $this->assertStringContainsString('php artisan migrate --force', $releaseScript);
        $this->assertStringContainsString('php artisan config:cache', $releaseScript);
        $this->assertStringContainsString('php artisan route:cache', $releaseScript);

        $composePath = dirname(base_path()).DIRECTORY_SEPARATOR.'docker-compose.yml';
        $this->assertFileExists($composePath);
        $compose = (string) File::get($composePath);
        $this->assertStringContainsString('backend-release:', $compose);
        $this->assertStringContainsString('release.sh', $compose);
        $this->assertStringContainsString('redis:7-alpine', $compose);
    }

    public function test_upload_works_end_to_end_with_public_avatar_and_private_material_storage(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $user = User::factory()->create();

        $pngBytes = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
        $avatar = UploadedFile::fake()->createWithContent('avatar.png', $pngBytes);
        $avatarResponse = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/profile/avatar', ['avatar' => $avatar]);

        $avatarResponse->assertOk();
        $avatarUrl = (string) ($avatarResponse->json('user.profile.avatar_url') ?? $avatarResponse->json('user.avatar_url'));
        $this->assertStringContainsString('/storage/avatars/', $avatarUrl);
        $this->assertNotEmpty(Storage::disk('public')->allFiles('avatars'));

        $pdfContent = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";
        $materialFile = UploadedFile::fake()->createWithContent('catatan-deploy.pdf', $pdfContent);

        $materialResponse = $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', 'upload-audit-224-key')
            ->post('/api/v1/materials', [
                'title' => 'Panduan Rilis Container',
                'description' => 'Catatan praktik terbaik Docker multi-stage.',
                'subject' => 'DevOps',
                'file' => $materialFile,
            ]);

        $materialResponse->assertCreated();
        $materialId = (int) $materialResponse->json('material.id');
        $signedUrl = (string) $materialResponse->json('material.file_url');

        $this->assertGreaterThan(0, $materialId);
        $this->assertStringContainsString('expiration=', $signedUrl);
        $this->assertNotEmpty(Storage::disk('local')->allFiles('materials'));
    }
}
