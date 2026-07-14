<?php

use App\Jobs\RecordWorkerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    Cache::put('runtime.scheduler.last_seen', now()->getTimestamp(), now()->addMinutes(10));
    RecordWorkerHeartbeat::dispatch();
})
    ->name('runtime-heartbeat')
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(5);

Schedule::command('job-alerts:dispatch')
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(10);

Schedule::command('jobs:expire')
    ->hourlyAt(5)
    ->onOneServer()
    ->withoutOverlapping(10);

Schedule::command('outbox:publish')
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(5);

Schedule::command('outbox:prune')
    ->dailyAt('03:40')
    ->onOneServer()
    ->withoutOverlapping(30);

Schedule::command('privacy:purge-erasure-trash')
    ->dailyAt('03:10')
    ->onOneServer()
    ->withoutOverlapping(30);

Schedule::command('resumes:dispatch-scans')
    ->everyTenMinutes()
    ->onOneServer()
    ->withoutOverlapping(10);

Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('02:15')
    ->onOneServer()
    ->withoutOverlapping(10);
