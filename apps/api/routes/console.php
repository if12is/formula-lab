<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('idempotency:prune')->daily();
Schedule::command('assistant:expire-consents')->hourly();

// U-05 / U-10: daily encrypted backup; monthly trial restore of the newest one into a throwaway database that is dropped afterwards.
Schedule::command('backup:run')->dailyAt((string) config('backup.schedule.daily_at'))->withoutOverlapping();
Schedule::command('backup:restore-test')
    ->monthlyOn((int) config('backup.schedule.restore_test_day'), (string) config('backup.schedule.restore_test_at'))
    ->withoutOverlapping();

// G-06: Sanad suppliers and purchases into the read-only mirror (a no-op until the LAN address and token are configured).
Schedule::command('sanad:sync-purchases')->hourly()->withoutOverlapping();

// V-04: the uptime self-check: readiness report into the structured log, the newest result for /system/health, error hook when not ready.
Schedule::command('monitoring:self-check')
    ->cron('*/'.max(1, (int) config('monitoring.self_check.every_minutes')).' * * * *')
    ->withoutOverlapping();

// V-03: the reference imports on a schedule, each leaving a row in etl_runs (lock, history, failure warning in the self-check): CosIng weekly, the Sanad price pull daily.
// The hand-extracted datasets (etl:codex, etl:did) are never scheduled: a person opens the standard.
Schedule::command('etl:cosing --scheduled')
    ->weeklyOn((int) config('reference_data.schedule.cosing.day'), (string) config('reference_data.schedule.cosing.at'))
    ->withoutOverlapping();
Schedule::command('etl:prices --scheduled')
    ->dailyAt((string) config('reference_data.schedule.prices.at'))
    ->withoutOverlapping();

// CL-2: the change feed keeps 90 days (config sync.retention_days, owner decision); daily, after the nightly backup window.
Schedule::command('sync:prune')->dailyAt('03:15')->withoutOverlapping();

// V-07: the sync status line in the structured log. Only when an interval is configured (config sync.status_log_every_minutes, null = no basis, not scheduled).
if (config('sync.status_log_every_minutes') !== null) {
    Schedule::command('sync:status --log')->cron('*/'.max(1, (int) config('sync.status_log_every_minutes')).' * * * *')->withoutOverlapping();
}

// X-02 / X-03: the weekly look at the pages that announce Egyptian / WTO TBT notices and CosIng / IFRA amendments. It only records and flags; nothing is applied.
Schedule::command('reference:watch --scheduled')
    ->weeklyOn((int) config('reference_data.watch.schedule.day'), (string) config('reference_data.watch.schedule.at'))
    ->withoutOverlapping();
