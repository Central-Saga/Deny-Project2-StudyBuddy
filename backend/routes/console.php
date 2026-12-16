<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('queue:prune-failed', [
    '--hours' => (int) config('queue.failed_prune_hours', 168),
])
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('prune-failed-jobs');

Schedule::command('studybuddy:monitor-failed-jobs')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('monitor-failed-jobs');

Schedule::command('studybuddy:dispatch-session-reminders')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('dispatch-session-reminders');

Schedule::command('sanctum:prune-expired', ['--hours' => 24])
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('prune-expired-sanctum-tokens');
