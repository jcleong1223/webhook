<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Schedule::command('app:retry-reconciliation-cron')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('app:stuck-process-recover-cron')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command("data:cleanup --webhook_event_delivery")
    ->monthlyOn(1, '2:00')
    ->onOneServer()
    ->evenInMaintenanceMode();

// Delivery attempts are the largest table (sanitized headers plus a response
// excerpt per attempt) and §26 retains them for a shorter window than the
// deliveries they belong to, so they need their own run rather than waiting
// for the 12-month event purge.
Schedule::command("data:cleanup --delivery_attempt")
    ->weeklyOn(0, '3:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->evenInMaintenanceMode();

// Staggered so three bulk purges do not contend for the same connections.
Schedule::command("data:cleanup --webhook_alert")
    ->monthlyOn(1, '2:20')
    ->onOneServer()
    ->evenInMaintenanceMode();

Schedule::command("data:cleanup --audit_log")
    ->monthlyOn(1, '2:40')
    ->onOneServer()
    ->evenInMaintenanceMode();
