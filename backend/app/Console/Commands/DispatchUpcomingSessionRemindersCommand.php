<?php

namespace App\Console\Commands;

use App\Jobs\SendStudySessionReminderJob;
use App\Models\StudySession;
use Illuminate\Console\Command;

class DispatchUpcomingSessionRemindersCommand extends Command
{
    protected $signature = 'studybuddy:dispatch-session-reminders {--minutes=60 : Jendela waktu sesi mendatang dalam menit}';

    protected $description = 'Menjadwalkan pengingat idempoten untuk sesi belajar yang akan dimulai.';

    public function handle(): int
    {
        $minutes = max(1, (int) $this->option('minutes'));
        $now = now();
        $until = $now->copy()->addMinutes($minutes);

        $sessionIds = StudySession::query()
            ->where('status', 'scheduled')
            ->whereBetween('scheduled_at', [$now, $until])
            ->pluck('id');

        foreach ($sessionIds as $sessionId) {
            SendStudySessionReminderJob::dispatch((int) $sessionId);
        }

        $this->info("Dispatched {$sessionIds->count()} study session reminder job(s).");

        return self::SUCCESS;
    }
}
