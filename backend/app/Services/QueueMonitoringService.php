<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class QueueMonitoringService
{
    public function __construct(
        private readonly ?ResilientCacheService $cache = null
    ) {}

    /**
     * @return array{failed_jobs_count: int, failed_jobs_last_24h: int, threshold: int, alert: bool}
     */
    public function summary(): array
    {
        $threshold = max(1, (int) config('queue.failed_alert_threshold', 5));

        try {
            $table = (string) config('queue.failed.table', 'failed_jobs');
            if (! Schema::hasTable($table)) {
                return [
                    'failed_jobs_count' => 0,
                    'failed_jobs_last_24h' => 0,
                    'threshold' => $threshold,
                    'alert' => false,
                ];
            }

            $total = (int) DB::table($table)->count();
            $last24h = (int) DB::table($table)
                ->where('failed_at', '>=', now()->subDay())
                ->count();

            return [
                'failed_jobs_count' => $total,
                'failed_jobs_last_24h' => $last24h,
                'threshold' => $threshold,
                'alert' => $total >= $threshold,
            ];
        } catch (Throwable) {
            return [
                'failed_jobs_count' => 0,
                'failed_jobs_last_24h' => 0,
                'threshold' => $threshold,
                'alert' => false,
            ];
        }
    }

    /**
     * @return array{failed_jobs_count: int, failed_jobs_last_24h: int, threshold: int, alert: bool, alert_dispatched: bool}
     */
    public function evaluateAndAlert(): array
    {
        $summary = $this->summary();
        $alertDispatched = false;

        if ($summary['alert']) {
            $cacheKey = 'queue:failed_jobs_alert_window';
            $cache = $this->cache ?? app(ResilientCacheService::class);

            $marker = $cache->remember($cacheKey, 300, static function () use ($summary, &$alertDispatched): string {
                Log::warning('Failed jobs threshold exceeded.', [
                    'failed_jobs_count' => $summary['failed_jobs_count'],
                    'failed_jobs_last_24h' => $summary['failed_jobs_last_24h'],
                    'threshold' => $summary['threshold'],
                ]);
                $alertDispatched = true;

                return 'alerted';
            });

            if (! is_string($marker)) {
                $alertDispatched = false;
            }
        }

        return [
            ...$summary,
            'alert_dispatched' => $alertDispatched,
        ];
    }
}
