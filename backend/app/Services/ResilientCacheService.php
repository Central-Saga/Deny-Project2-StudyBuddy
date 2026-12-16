<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ResilientCacheService
{
    public function remember(string $key, int $ttlSeconds, Closure $callback): mixed
    {
        $this->assertPositiveTtl($ttlSeconds);

        try {
            return Cache::remember($key, $ttlSeconds, $callback);
        } catch (Throwable $exception) {
            Log::warning('Cache read/write failed; falling back to primary source (fail-open).', [
                'cache_key' => $key,
                'error_class' => $exception::class,
            ]);

            return $callback();
        }
    }

    public function put(string $key, mixed $value, int $ttlSeconds): bool
    {
        $this->assertPositiveTtl($ttlSeconds);

        try {
            return Cache::put($key, $value, $ttlSeconds);
        } catch (Throwable $exception) {
            Log::warning('Cache write failed (fail-open).', [
                'cache_key' => $key,
                'error_class' => $exception::class,
            ]);

            return false;
        }
    }

    public function forget(string $key): bool
    {
        try {
            return Cache::forget($key);
        } catch (Throwable $exception) {
            Log::warning('Cache invalidation failed (fail-open).', [
                'cache_key' => $key,
                'error_class' => $exception::class,
            ]);

            return false;
        }
    }

    private function assertPositiveTtl(int $ttlSeconds): void
    {
        if ($ttlSeconds <= 0) {
            throw new InvalidArgumentException('Cache TTL harus lebih besar dari 0 detik.');
        }
    }
}
