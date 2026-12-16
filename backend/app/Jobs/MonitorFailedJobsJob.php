<?php

namespace App\Jobs;

use App\Services\QueueMonitoringService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class MonitorFailedJobsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    /** @var list<int> */
    public array $backoff = [15, 60];

    public function uniqueId(): string
    {
        return 'monitor-failed-jobs';
    }

    public function handle(QueueMonitoringService $monitoring): void
    {
        $monitoring->evaluateAndAlert();
    }

    public function failed(Throwable $exception): void
    {
        Log::error('MonitorFailedJobsJob failed.', [
            'job' => self::class,
            'error_class' => $exception::class,
        ]);
    }
}
