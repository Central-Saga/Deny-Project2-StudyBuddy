<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use Closure;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RouteAndConfigCacheAuditTest extends TestCase
{
    public function test_routes_directory_has_zero_route_closures_and_registered_routes_use_controllers(): void
    {
        $routeFiles = glob(base_path('routes/*.php')) ?: [];
        $this->assertNotEmpty($routeFiles);

        $closureViolations = [];
        $pattern = '/Route::(?:get|post|put|patch|delete|options|any|match|fallback)\s*\(.*(?:\bfunction\b|\bfn\b)/i';

        foreach ($routeFiles as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            foreach ($lines as $index => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $closureViolations[] = basename($file).':'.($index + 1).': '.trim($line);
                }
            }
        }

        $this->assertSame([], $closureViolations, 'Route files must not define HTTP route closures.');

        $closureActions = [];
        $homeRoute = Route::getRoutes()->getByName('home');

        $this->assertNotNull($homeRoute);
        $this->assertSame(HomeController::class, $homeRoute->getActionName());

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            // Skip Laravel built-in framework routes outside application routes/ directory.
            if ($uri === 'up' || str_starts_with($uri, 'sanctum/') || str_starts_with($uri, 'storage/')) {
                continue;
            }

            $uses = $route->getAction('uses');
            if ($uses instanceof Closure) {
                $closureActions[] = implode('|', $route->methods()).' '.$uri;
            }
        }

        $this->assertSame([], $closureActions, 'All application HTTP routes must point to controller actions.');
    }

    public function test_no_direct_env_calls_outside_config_directory(): void
    {
        $directories = [
            base_path('app'),
            base_path('routes'),
        ];

        $scannedFiles = 0;
        $violations = [];

        foreach ($directories as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $scannedFiles++;
                $contents = file_get_contents($file->getPathname()) ?: '';

                if (preg_match('/\benv\s*\(/', $contents) === 1) {
                    $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                }
            }
        }

        $this->assertGreaterThan(10, $scannedFiles);
        $this->assertSame([], $violations, 'Application code outside config/ must read via config(), not env().');
    }

    public function test_home_route_returns_welcome_view_with_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertViewIs('welcome')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_route_cache_and_config_cache_commands_succeed_cleanly(): void
    {
        $artisan = base_path('artisan');
        $routeCacheFile = base_path('bootstrap/cache/routes-v7.php');
        $configCacheFile = base_path('bootstrap/cache/config.php');

        try {
            $routeCacheProcess = new Process([PHP_BINARY, $artisan, 'route:cache'], base_path());
            $routeCacheProcess->run();

            $this->assertSame(
                0,
                $routeCacheProcess->getExitCode(),
                'php artisan route:cache failed: '.$routeCacheProcess->getOutput().$routeCacheProcess->getErrorOutput()
            );
            $this->assertStringContainsString('Routes cached successfully', $routeCacheProcess->getOutput());
            $this->assertFileExists($routeCacheFile);

            $configCacheProcess = new Process([PHP_BINARY, $artisan, 'config:cache'], base_path());
            $configCacheProcess->run();

            $this->assertSame(
                0,
                $configCacheProcess->getExitCode(),
                'php artisan config:cache failed: '.$configCacheProcess->getOutput().$configCacheProcess->getErrorOutput()
            );
            $this->assertStringContainsString('Configuration cached successfully', $configCacheProcess->getOutput());
            $this->assertFileExists($configCacheFile);
        } finally {
            (new Process([PHP_BINARY, $artisan, 'route:clear'], base_path()))->run();
            (new Process([PHP_BINARY, $artisan, 'config:clear'], base_path()))->run();
        }

        $this->assertFileDoesNotExist($routeCacheFile);
        $this->assertFileDoesNotExist($configCacheFile);
    }
}
