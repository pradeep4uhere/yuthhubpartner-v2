<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatically detect learner sync jobs that have stopped sending heartbeats.
Schedule::command('learners:fail-stale-runs --minutes=15')
    ->everyMinute()
    ->withoutOverlapping();

    // Dispatch incremental learner synchronization every day at 2:00 AM.
Schedule::command('learners:dispatch-incremental')
    ->dailyAt('02:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping();

    // Synchronize learner assignments every night at 2 AM.
Schedule::command('learners:sync-field-agent-assignments')
    ->dailyAt('04:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping();
