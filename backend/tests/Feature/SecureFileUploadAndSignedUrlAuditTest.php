<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecureFileUploadAndSignedUrlAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveUser(): User
    {
        $user = User::factory()->create();
        $user->role = User::ROLE_USER;
        $user->account_status = User::STATUS_ACTIVE;
        $user->save();

        return $user;
    }

    public function test_private_disk_serving_and_temporary_url_are_configured_in_production_code(): void
    {
        $this->assertTrue((bool) config('filesystems.disks.local.serve'));
        $this->assertGreaterThanOrEqual(1, (int) config('filesystems.signed_url_ttl_minutes'));

        $serviceSource = file_get_contents(app_path('Services/PrivateFileService.php'));
        $this->assertIsString($serviceSource);
        $this->assertStringContainsString('->temporaryUrl(', $serviceSource);
    }

    public function test_dangerous_and_oversized_material_and_avatar_uploads_are_rejected_with_422(): void
    {
        Storage::fake('local', ['serve' => true]);
        Storage::fake('public');

        $user = $this->createActiveUser();

        // 1. PHP script uploaded directly
        $phpFile = UploadedFile::fake()->createWithContent('shell.php', "<?php echo 'pwned'; ?>");
        $this->actingAs($user, 'sanctum')
            ->post('/api/v1/materials', [
                'title' => 'Shell Script',
                'subject' => 'Keamanan',
                'file' => $phpFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // 2. PHP payload disguised with .pdf extension (magic bytes check)
        $fakePdf = UploadedFile::fake()->createWithContent('fake.pdf', "<?php system('id'); ?>");
        $this->actingAs($user, 'sanctum')
            ->post('/api/v1/materials', [
                'title' => 'Fake PDF',
                'subject' => 'Keamanan',
                'file' => $fakePdf,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // 3. Oversized material (> 10 MB)
        $oversizedMaterial = UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf');
        $this->actingAs($user, 'sanctum')
            ->post('/api/v1/materials', [
                'title' => 'Oversized PDF',
                'subject' => 'Keamanan',
                'file' => $oversizedMaterial,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // 4. SVG / HTML disguised as avatar & oversized avatar (> 2 MB)
        $svgAvatar = UploadedFile::fake()->createWithContent(
            'xss.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );
        $this->actingAs($user, 'sanctum')
            ->post('/api/v1/profile/avatar', [
                'avatar' => $svgAvatar,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar']);

        $oversizedAvatar = UploadedFile::fake()->create('big.png', 3000, 'image/png');
        $this->actingAs($user, 'sanctum')
            ->post('/api/v1/profile/avatar', [
                'avatar' => $oversizedAvatar,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar']);

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_valid_material_upload_uses_private_disk_uuid_filename_and_signed_temporary_url(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser();
        $pdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $file = UploadedFile::fake()->createWithContent('../../../evil-name.pdf', $pdfContent);

        $storedPath = '';

        try {
            $response = $this->actingAs($user, 'sanctum')
                ->post('/api/v1/materials', [
                    'title' => 'Catatan Aman',
                    'description' => 'Disimpan di disk privat.',
                    'subject' => 'Keamanan Web',
                    'file' => $file,
                ], ['Accept' => 'application/json'])
                ->assertCreated();

            $storedPath = (string) $response->json('material.file_path');
            $fileUrl = (string) $response->json('material.file_url');

            $this->assertStringStartsWith('materials/', $storedPath);
            $this->assertStringNotContainsString('evil-name', $storedPath);
            $this->assertStringNotContainsString('..', $storedPath);
            $this->assertMatchesRegularExpression('/^materials\/[0-9a-f\-]{36}\.pdf$/i', $storedPath);

            $this->assertTrue(Storage::disk('local')->exists($storedPath));
            Storage::disk('public')->assertMissing($storedPath);

            $this->assertStringContainsString('signature=', $fileUrl);
            $this->assertStringContainsString('expires=', $fileUrl);
        } finally {
            if ($storedPath !== '' && Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }
        }
    }

    public function test_signed_temporary_url_serves_valid_file_and_rejects_tampered_or_expired_urls(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser();
        $pdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $file = UploadedFile::fake()->createWithContent('modul-privat.pdf', $pdfContent);

        $storedPath = '';

        try {
            $response = $this->actingAs($user, 'sanctum')
                ->post('/api/v1/materials', [
                    'title' => 'Modul Privat',
                    'description' => 'Uji signed URL.',
                    'subject' => 'Keamanan Web',
                    'file' => $file,
                ], ['Accept' => 'application/json'])
                ->assertCreated();

            $storedPath = (string) $response->json('material.file_path');
            $signedUrl = (string) $response->json('material.file_url');
            $this->assertNotSame('', $signedUrl);

            // 1. Valid signed URL returns 200 and serves exact uploaded bytes
            $validResponse = $this->get($signedUrl);
            $validResponse->assertOk();
            $this->assertSame($pdfContent, $validResponse->streamedContent());

            // 2. Tampered signature returns 403 Forbidden
            $tamperedUrl = preg_replace('/signature=([0-9a-f])/', 'signature=z', $signedUrl, 1) ?? ($signedUrl.'x');
            if ($tamperedUrl === $signedUrl) {
                $tamperedUrl = $signedUrl.'tampered';
            }
            $this->get($tamperedUrl)->assertForbidden();

            // 3. Expired signed URL (> 15 min TTL) returns 403 Forbidden
            Carbon::setTestNow(now()->addMinutes(20));
            try {
                $this->get($signedUrl)->assertForbidden();
            } finally {
                Carbon::setTestNow();
            }
        } finally {
            if ($storedPath !== '' && Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }
        }
    }
}
