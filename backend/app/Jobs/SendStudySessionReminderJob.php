<?php

namespace App\Jobs;

use App\Models\StudySession;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SendStudySessionReminderJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $studySessionId
    ) {}

    public function uniqueId(): string
    {
        return 'study-session-reminder:'.$this->studySessionId;
    }

    public function handle(): void
    {
        $session = StudySession::query()
            ->with(['participants:id,study_session_id,user_id'])
            ->find($this->studySessionId);

        if (! $session || $session->status === 'cancelled') {
            return;
        }

        $recipientIds = $session->participants
            ->pluck('user_id')
            ->push($session->host_id)
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($recipientIds->isEmpty()) {
            return;
        }

        $now = now();
        $sessionMarker = '"study_session_id":'.$session->id;

        DB::transaction(static function () use ($recipientIds, $session, $now, $sessionMarker): void {
            foreach ($recipientIds as $userId) {
                $alreadySent = DB::table('notifications')
                    ->where('notifiable_type', User::class)
                    ->where('notifiable_id', $userId)
                    ->where('type', 'session_reminder')
                    ->where('data', 'like', '%'.$sessionMarker.'%')
                    ->exists();

                if ($alreadySent) {
                    continue;
                }

                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'type' => 'session_reminder',
                    'notifiable_type' => User::class,
                    'notifiable_id' => $userId,
                    'data' => json_encode([
                        'title' => 'Pengingat Sesi Belajar',
                        'message' => "Sesi belajar \"{$session->title}\" akan segera dimulai.",
                        'study_session_id' => (int) $session->id,
                        'scheduled_at' => $session->scheduled_at?->toIso8601String(),
                    ], JSON_THROW_ON_ERROR),
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function failed(Throwable $exception): void
    {
        Log::error('SendStudySessionReminderJob failed.', [
            'job' => self::class,
            'study_session_id' => $this->studySessionId,
            'error_class' => $exception::class,
        ]);
    }
}
