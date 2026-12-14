<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PrivateFileService
{
    private const SAFE_MATERIAL_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx',
        'zip', 'rar', 'txt', 'jpg', 'jpeg', 'png', 'webp',
    ];

    private const SAFE_IMAGE_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp',
    ];

    public function storePrivate(UploadedFile $file, string $directory = 'materials'): string
    {
        $extension = $this->resolveSafeExtension($file, self::SAFE_MATERIAL_EXTENSIONS, 'bin');
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, 'local');

        return is_string($storedPath) ? $storedPath : "{$directory}/{$filename}";
    }

    public function storePublicImage(UploadedFile $file, string $directory = 'avatars'): string
    {
        $extension = $this->resolveSafeExtension($file, self::SAFE_IMAGE_EXTENSIONS, 'jpg');
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, 'public');

        return is_string($storedPath) ? $storedPath : "{$directory}/{$filename}";
    }

    public function temporaryUrl(?string $path, ?int $ttlMinutes = null): ?string
    {
        if (! $path || $this->hasTraversal($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $ttl = max(1, $ttlMinutes ?? (int) config('filesystems.signed_url_ttl_minutes', 15));

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->temporaryUrl($path, now()->addMinutes($ttl));
        }

        if (Storage::disk('public')->exists($path)) {
            return url(Storage::disk('public')->url($path));
        }

        return Storage::disk('local')->temporaryUrl($path, now()->addMinutes($ttl));
    }

    public function resolveDownloadPath(?string $path): ?string
    {
        if (! $path || $this->hasTraversal($path)) {
            return null;
        }

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->path($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->path($path);
        }

        return null;
    }

    public function exists(?string $path): bool
    {
        if (! $path || $this->hasTraversal($path)) {
            return false;
        }

        return Storage::disk('local')->exists($path) || Storage::disk('public')->exists($path);
    }

    public function delete(?string $path): void
    {
        if (! $path || $this->hasTraversal($path)) {
            return;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return;
        }

        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * @param  list<string>  $allowedExtensions
     */
    private function resolveSafeExtension(
        UploadedFile $file,
        array $allowedExtensions,
        string $fallback
    ): string {
        $guessed = strtolower((string) $file->guessExtension());
        if ($guessed !== '' && in_array($guessed, $allowedExtensions, true)) {
            return $guessed;
        }

        $client = strtolower((string) $file->getClientOriginalExtension());
        if ($client !== '' && in_array($client, $allowedExtensions, true)) {
            return $client;
        }

        return $fallback;
    }

    private function hasTraversal(string $path): bool
    {
        return str_contains($path, '..') || str_contains($path, "\0");
    }
}
