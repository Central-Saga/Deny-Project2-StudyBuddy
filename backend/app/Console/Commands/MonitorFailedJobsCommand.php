<?php

namespace App\Console\Commands;

use App\Jobs\MonitorFailedJobsJob;
use App\Services\QueueMonitoringService;
use Illuminate\Console\Command;

class MonitorFailedJobsCommand extends Command
{
    protected $signature = 'studybuddy:monitor-failed-jobs {--dispatch-job : Antrekan MonitorFailedJobsJob ke worker queue}';

    protected $description = 'Memantau jumlah failed_jobs dan mencatat peringatan bila melewati ambang batas.';

    public function handle(QueueMonitoringService $monitoring): int
    {
        if ((bool) $this->option('dispatch-job')) {
            MonitorFailedJobsJob::dispatch();
            $this->info('MonitorFailedJobsJob dispatched to queue.');

            return self::SUCCESS;
        }

        $result = $monitoring->evaluateAndAlert();
        $status = $result['alert'] ? 'ALERT' : 'OK';

        $this->info(sprintf(
            '[queue:monitor] status=%s failed_jobs=%d last_24h=%d threshold=%d',
            $status,
            $result['failed_jobs_count'],
            $result['failed_jobs_last_24h'],
            $result['threshold']
        ));

        return self::SUCCESS;
    }
}
