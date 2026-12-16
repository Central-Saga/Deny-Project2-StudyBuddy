<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Throwable;

class HealthCheckService
{
    public function __construct(
        private readonly ?QueueMonitoringService $queueMonitoring = null
    ) {}

    /**
     * @return array{status: string, app: string, timestamp: string}
     */
    public function liveness(): array
    {
        return [
            'status' => 'ok',
            'app' => (string) config('app.name', 'StudyBuddy'),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{
     *     healthy: bool,
     *     payload: array{
     *         status: string,
     *         app: string,
     *         timestamp: string,
     *         checks: array{
     *             database: array<string, mixed>,
     *             redis: array<string, mixed>,
     *             queue: array<string, mixed>
     *         }
     *     }
     * }
     */
    public function readiness(): array
    {
        $database = $this->checkDatabase();
        $redis = $this->checkCacheOrRedis();
        $queue = $this->checkQueue();

        $healthy = $database['status'] === 'ok'
            && $redis['status'] === 'ok'
            && $queue['status'] === 'ok';

        return [
            'healthy' => $healthy,
            'payload' => [
                'status' => $healthy ? 'ok' : 'degraded',
                'app' => (string) config('app.name', 'StudyBuddy'),
                'timestamp' => now()->toIso8601String(),
                'checks' => [
                    'database' => $database,
                    'redis' => $redis,
                    'queue' => $queue,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkDatabase(): array
    {
        $driver = (string) config('database.default', 'pgsql');
        $start = microtime(true);

        try {
            $result = DB::selectOne('SELECT 1 AS ok');
            $ok = $result !== null;

            return [
                'status' => $ok ? 'ok' : 'down',
                'driver' => $driver,
                'latency_ms' => $this->elapsedMs($start),
            ];
        } catch (Throwable) {
            return [
                'status' => 'down',
                'driver' => $driver,
                'latency_ms' => $this->elapsedMs($start),
                'error' => 'Database connection failed.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkCacheOrRedis(): array
    {
        $cacheDriver = (string) config('cache.default', 'database');
        $usesRedis = $cacheDriver === 'redis';
        $start = microtime(true);

        try {
            if ($usesRedis) {
                $pong = Redis::connection()->ping();
                $ok = (bool) $pong;

                return [
                    'status' => $ok ? 'ok' : 'down',
                    'driver' => 'redis',
                    'redis_configured' => true,
                    'latency_ms' => $this->elapsedMs($start),
                ];
            }

            $probeKey = 'health_check_probe_'.bin2hex(random_bytes(4));
            Cache::put($probeKey, 'ok', 10);
            $ok = Cache::get($probeKey) === 'ok';
            Cache::forget($probeKey);

            return [
                'status' => $ok ? 'ok' : 'down',
                'driver' => $cacheDriver,
                'redis_configured' => false,
                'latency_ms' => $this->elapsedMs($start),
            ];
        } catch (Throwable) {
            return [
                'status' => 'down',
                'driver' => $cacheDriver,
                'redis_configured' => $usesRedis,
                'latency_ms' => $this->elapsedMs($start),
                'error' => 'Cache/Redis check failed.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkQueue(): array
    {
        $driver = (string) config('queue.default', 'sync');
        $start = microtime(true);
        $failedSummary = ($this->queueMonitoring ?? app(QueueMonitoringService::class))->summary();

        try {
            if ($driver === 'redis') {
                $pong = Redis::connection()->ping();
                $ok = (bool) $pong;

                return [
                    'status' => $ok ? 'ok' : 'down',
                    'driver' => $driver,
                    'latency_ms' => $this->elapsedMs($start),
                    'failed_jobs_count' => $failedSummary['failed_jobs_count'],
                    'failed_jobs_alert' => $failedSummary['alert'],
                ];
            }

            if ($driver === 'database') {
                $table = (string) config('queue.connections.database.table', 'jobs');
                $ok = Schema::hasTable($table);

                return [
                    'status' => $ok ? 'ok' : 'down',
                    'driver' => $driver,
                    'latency_ms' => $this->elapsedMs($start),
                    'failed_jobs_count' => $failedSummary['failed_jobs_count'],
                    'failed_jobs_alert' => $failedSummary['alert'],
                ];
            }

            return [
                'status' => 'ok',
                'driver' => $driver,
                'latency_ms' => $this->elapsedMs($start),
                'failed_jobs_count' => $failedSummary['failed_jobs_count'],
                'failed_jobs_alert' => $failedSummary['alert'],
            ];
        } catch (Throwable) {
            return [
                'status' => 'down',
                'driver' => $driver,
                'latency_ms' => $this->elapsedMs($start),
                'failed_jobs_count' => $failedSummary['failed_jobs_count'],
                'failed_jobs_alert' => $failedSummary['alert'],
                'error' => 'Queue backend check failed.',
            ];
        }
    }

    private function elapsedMs(float $start): float
    {
        return round((microtime(true) - $start) * 1000, 2);
    }
}
