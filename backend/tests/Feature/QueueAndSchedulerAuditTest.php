<?php

namespace Tests\Feature;

use App\Jobs\MonitorFailedJobsJob;
use App\Jobs\SendStudySessionReminderJob;
use App\Models\SessionParticipant;
use App\Models\StudyGroup;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use ReflectionClass;
use Tests\TestCase;

class QueueAndSchedulerAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_defines_production_tasks_including_minute_cron_and_failed_jobs_prune(): void
    {
        $consoleRoutes = (string) File::get(base_path('routes/console.php'));
        $this->assertStringContainsString('Schedule::', $consoleRoutes);

        /** @var Schedule $schedule */
        $schedule = app(Schedule::class);
        $events = $schedule->events();
        $this->assertGreaterThanOrEqual(4, count($events));

        $commands = [];
        $reminderExpression = null;

        foreach ($events as $event) {
            $cmd = (string) $event->command;
            $commands[] = $cmd;
            $this->assertTrue($event->withoutOverlapping, "Task {$cmd} wajib memakai withoutOverlapping().");

            if (str_contains($cmd, 'studybuddy:dispatch-session-reminders')) {
                $reminderExpression = $event->expression;
            }
        }

        $joined = implode("\n", $commands);
        $this->assertStringContainsString('queue:prune-failed', $joined);
        $this->assertStringContainsString('studybuddy:monitor-failed-jobs', $joined);
        $this->assertStringContainsString('studybuddy:dispatch-session-reminders', $joined);
        $this->assertStringContainsString('sanctum:prune-expired', $joined);
        $this->assertSame('* * * * *', $reminderExpression);

        $exitCode = Artisan::call('schedule:list');
        $output = Artisan::output();
        $this->assertSame(0, $exitCode);
        $this->assertStringNotContainsString('No scheduled tasks', $output);
        $this->assertStringContainsString('queue:prune-failed', $output);
    }

    public function test_jobs_implement_should_queue_and_should_be_unique_with_retry_timeout_and_unique_for(): void
    {
        $jobInstances = [
            new SendStudySessionReminderJob(42),
            new MonitorFailedJobsJob,
        ];

        foreach ($jobInstances as $job) {
            $reflection = new ReflectionClass($job);

            $this->assertTrue($reflection->implementsInterface(ShouldQueue::class));
            $this->assertTrue($reflection->implementsInterface(ShouldBeUnique::class));
            $this->assertGreaterThan(0, $job->uniqueFor);
            $this->assertNotSame('', $job->uniqueId());
            $this->assertGreaterThanOrEqual(2, $job->tries);
            $this->assertGreaterThan(0, $job->timeout);
            $this->assertNotEmpty($job->backoff);
            $this->assertTrue($reflection->hasMethod('failed'));
        }
    }

    public function test_study_session_reminder_job_is_idempotent_when_executed_twice(): void
    {
        $host = User::factory()->create();
        $participantUser = User::factory()->create();
        $subject = Subject::factory()->create();

        $group = StudyGroup::factory()->create([
            'creator_id' => $host->id,
            'subject_id' => $subject->id,
        ]);

        $session = StudySession::factory()->create([
            'host_id' => $host->id,
            'study_group_id' => $group->id,
            'subject_id' => $subject->id,
            'status' => 'scheduled',
            'scheduled_at' => now()->addMinutes(30),
        ]);

        $participant = new SessionParticipant([
            'study_session_id' => $session->id,
            'user_id' => $participantUser->id,
        ]);
        $participant->role = 'participant';
        $participant->save();

        $job = new SendStudySessionReminderJob($session->id);

        // Eksekusi 1x
        $job->handle();
        $countAfterFirstRun = DB::table('notifications')
            ->where('type', 'session_reminder')
            ->count();
        $this->assertSame(2, $countAfterFirstRun);

        // Eksekusi ke-2 (wajib idempoten -> 0 duplikasi)
        $job->handle();
        $countAfterSecondRun = DB::table('notifications')
            ->where('type', 'session_reminder')
            ->count();
        $this->assertSame($countAfterFirstRun, $countAfterSecondRun);

        // Verifikasi ShouldBeUnique lock mencegah enqueue duplikat
        Queue::fake();
        SendStudySessionReminderJob::dispatch($session->id);
        SendStudySessionReminderJob::dispatch($session->id);
        Queue::assertPushed(SendStudySessionReminderJob::class, 1);
    }

    public function test_failed_jobs_monitoring_alerts_above_threshold_and_is_exposed_in_readiness(): void
    {
        config()->set('queue.failed_alert_threshold', 1);
        Cache::forget('queue:failed_jobs_alert_window');

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => json_encode(['secret_token' => 'top-secret-do-not-leak'], JSON_THROW_ON_ERROR),
            'exception' => 'RuntimeException: simulated worker failure',
            'failed_at' => now()->subHours(2),
        ]);

        $readyResponse = $this->getJson('/api/v1/health/ready');
        $readyResponse->assertOk()
            ->assertJsonPath('checks.queue.failed_jobs_count', 1)
            ->assertJsonPath('checks.queue.failed_jobs_alert', true);
        $this->assertStringNotContainsString('top-secret-do-not-leak', (string) $readyResponse->getContent());

        Log::spy();
        $exitCode = Artisan::call('studybuddy:monitor-failed-jobs');
        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('status=ALERT', Artisan::output());
        Log::shouldHaveReceived('warning')->atLeast()->once();

        $pruneExitCode = Artisan::call('queue:prune-failed', ['--hours' => 0]);
        $this->assertSame(0, $pruneExitCode);
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_worker_and_scheduler_container_scripts_and_compose_are_production_ready(): void
    {
        $workerScript = (string) File::get(base_path('docker/worker.sh'));
        $schedulerScript = (string) File::get(base_path('docker/scheduler.sh'));

        $this->assertStringContainsString('queue:work', $workerScript);
        $this->assertStringContainsString('expose_php=0', $workerScript);
        $this->assertDoesNotMatchRegularExpression('/artisan\s+migrate\b/i', $workerScript);

        $this->assertStringContainsString('schedule:work', $schedulerScript);
        $this->assertStringContainsString('expose_php=0', $schedulerScript);
        $this->assertDoesNotMatchRegularExpression('/artisan\s+migrate\b/i', $schedulerScript);

        $compose = (string) File::get(dirname(base_path()).DIRECTORY_SEPARATOR.'docker-compose.yml');
        $this->assertStringContainsString('backend-worker:', $compose);
        $this->assertStringContainsString('backend-scheduler:', $compose);
        $this->assertStringContainsString('worker.sh', $compose);
        $this->assertStringContainsString('scheduler.sh', $compose);
    }
}
