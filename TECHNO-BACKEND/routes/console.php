<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Weekly database backup to the "backups" disk (Supabase Storage in
// production, under backups/), with retention pruning and a health check.
// Database only: uploaded documents already live in durable storage.
// Weekly, not nightly, because every dump is read out of the hosted database
// and counts toward its monthly data-transfer quota.
// The scheduler is started by docker-entrypoint.sh (RUN_SCHEDULER, on by
// default); locally, run `php artisan schedule:work` in a terminal.
Schedule::command('backup:clean')->weeklyOn(0, '01:30')->timezone('Asia/Manila')->withoutOverlapping()->onOneServer();
Schedule::command('backup:run --only-db')->weeklyOn(0, '02:00')->timezone('Asia/Manila')->withoutOverlapping()->onOneServer();
Schedule::command('backup:monitor')->weeklyOn(0, '03:00')->timezone('Asia/Manila')->onOneServer();

// Time-based notifications: defense reminders (24 hours ahead) and task
// deadline reminders (the day before). Each is sent once.
Schedule::command('notifications:send-reminders')->hourly()->timezone('Asia/Manila')->withoutOverlapping()->onOneServer();
