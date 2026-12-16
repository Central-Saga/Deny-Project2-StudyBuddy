<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\User;
use App\Services\ResilientCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class CacheAndRedisSecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function parseEnv(string $path): array
    {
        $entries = [];

        foreach (preg_split('/\r?\n/', (string) File::get($path)) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (preg_match('/^([A-Z0-9_]+)=(.*)$/', $trimmed, $m) === 1) {
                $entries[$m[1]] = trim($m[2], " \t\"'");
            }
        }

        return $entries;
    }

    public function test_horizontal_scaling_drivers_and_redis_prefix_timeout_are_configured_without_local_state(): void
    {
        $cacheConfig = (string) File::get(config_path('cache.php'));
        $sessionConfig = (string) File::get(config_path('session.php'));
        $queueConfig = (string) File::get(config_path('queue.php'));

        $this->assertStringContainsString("env('CACHE_STORE', 'redis')", $cacheConfig);
        $this->assertStringContainsString("env('SESSION_DRIVER', 'redis')", $sessionConfig);
        $this->assertStringContainsString("env('QUEUE_CONNECTION', 'redis')", $queueConfig);

        $this->assertNotEmpty(config('database.redis.options.prefix'));
        $this->assertGreaterThan(0, (float) config('database.redis.default.timeout'));
        $this->assertGreaterThan(0, (float) config('database.redis.default.read_timeout'));
        $this->assertGreaterThan(0, (float) config('database.redis.cache.timeout'));
        $this->assertGreaterThan(0, (float) config('database.redis.cache.read_timeout'));

        $templates = [
            base_path('.env.example'),
            base_path('.env.development.example'),
            base_path('.env.staging.example'),
            base_path('.env.production.example'),
        ];

        $cachePrefixes = [];
        $redisPrefixes = [];

        foreach ($templates as $templatePath) {
            $env = $this->parseEnv($templatePath);

            $this->assertSame('redis', $env['CACHE_STORE'] ?? null, $templatePath);
            $this->assertSame('redis', $env['SESSION_DRIVER'] ?? null, $templatePath);
            $this->assertSame('redis', $env['QUEUE_CONNECTION'] ?? null, $templatePath);
            $this->assertNotEmpty($env['CACHE_PREFIX'] ?? '', $templatePath);
            $this->assertNotEmpty($env['REDIS_PREFIX'] ?? '', $templatePath);

            $cachePrefixes[] = $env['CACHE_PREFIX'];
            $redisPrefixes[] = $env['REDIS_PREFIX'];
        }

        $this->assertCount(4, array_unique($cachePrefixes));
        $this->assertCount(4, array_unique($redisPrefixes));

        $composePath = dirname(base_path()).DIRECTORY_SEPARATOR.'docker-compose.yml';
        $this->assertFileExists($composePath);
        $compose = (string) File::get($composePath);
        $this->assertStringContainsString('redis:7-alpine', $compose);
        $this->assertStringContainsString('--maxmemory', $compose);
    }

    public function test_all_cache_writes_in_application_enforce_explicit_ttl_and_no_local_state(): void
    {
        $forbiddenPatterns = [
            'rememberForever',
            '::forever(',
            '$_SESSION',
            'session_start(',
        ];

        $violations = [];
        $nullTtlViolations = [];

        foreach (File::allFiles(app_path()) as $file) {
            $content = (string) File::get($file->getPathname());
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());

            foreach ($forbiddenPatterns as $pattern) {
                if (str_contains($content, $pattern)) {
                    $violations[] = "{$relative}:{$pattern}";
                }
            }

            if (preg_match('/Cache::(remember|put|add)\s*\([^,]+,\s*null\b/i', $content) === 1) {
                $nullTtlViolations[] = $relative;
            }
        }

        $this->assertSame([], $violations, 'Ditemukan cache tanpa TTL atau state lokal: '.implode(', ', $violations));
        $this->assertSame([], $nullTtlViolations, 'Ditemukan TTL null pada operasi Cache: '.implode(', ', $nullTtlViolations));

        $cacheService = app(ResilientCacheService::class);

        $rememberRejected = false;
        try {
            $cacheService->remember('audit:zero-ttl', 0, static fn (): string => 'x');
        } catch (InvalidArgumentException) {
            $rememberRejected = true;
        }
        $this->assertTrue($rememberRejected);

        $putRejected = false;
        try {
            $cacheService->put('audit:negative-ttl', 'x', -10);
        } catch (InvalidArgumentException) {
            $putRejected = true;
        }
        $this->assertTrue($putRejected);
    }

    public function test_cache_fails_open_gracefully_when_cache_store_is_unavailable(): void
    {
        $user = User::factory()->create();
        Subject::create([
            'code' => 'IF223',
            'name' => 'Sistem Terdistribusi',
            'slug' => 'sistem-terdistribusi',
        ]);

        Log::spy();

        Cache::partialMock()
            ->shouldReceive('remember')
            ->andThrow(new RuntimeException('Redis connection refused'));

        Cache::partialMock()
            ->shouldReceive('forget')
            ->andThrow(new RuntimeException('Redis connection refused'));

        $cacheService = app(ResilientCacheService::class);
        $fallbackValue = $cacheService->remember('audit:fail-open', 60, static fn (): string => 'primary-db-value');

        $this->assertSame('primary-db-value', $fallbackValue);
        $this->assertFalse($cacheService->forget('audit:fail-open'));

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/subjects');

        $response->assertOk()
            ->assertJsonFragment([
                'code' => 'IF223',
                'name' => 'Sistem Terdistribusi',
            ]);

        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_subjects_endpoint_caches_with_explicit_ttl_when_cache_is_healthy(): void
    {
        $user = User::factory()->create();
        Subject::create([
            'code' => 'IF224',
            'name' => 'Keamanan Sistem',
            'slug' => 'keamanan-sistem',
        ]);

        Cache::forget('subjects:list');

        $firstResponse = $this->actingAs($user, 'sanctum')->getJson('/api/v1/subjects');
        $firstResponse->assertOk()
            ->assertJsonFragment([
                'code' => 'IF224',
                'name' => 'Keamanan Sistem',
            ]);

        $this->assertTrue(Cache::has('subjects:list'));
        $this->assertGreaterThan(0, (int) config('cache.ttl.subjects'));

        $secondResponse = $this->actingAs($user, 'sanctum')->getJson('/api/v1/subjects');
        $secondResponse->assertOk()
            ->assertJsonFragment([
                'code' => 'IF224',
                'name' => 'Keamanan Sistem',
            ]);
    }
}
