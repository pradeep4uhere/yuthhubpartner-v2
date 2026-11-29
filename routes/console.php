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
