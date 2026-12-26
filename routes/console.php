<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Module 2: automatic re-crawls, monthly re-verification, retention of raw crawl rows.
Schedule::command('crawl:scheduled')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('verification:recheck')->monthlyOn(1, '03:00')->withoutOverlapping();
Schedule::command('crawl:prune')->weeklyOn(0, '04:00')->withoutOverlapping();

// Module A1: scheduled subscription plan changes.
Schedule::command('subscriptions:apply-pending')->dailyAt('00:30')->withoutOverlapping()->onOneServer();

// Module 5: daily incremental import of Google Search Console / Analytics data (jobs are staggered by the command).
Schedule::command('google:sync')->dailyAt('05:00')->withoutOverlapping()->onOneServer();

// Module 6: nightly refresh of keywords, ranking snapshots and opportunities (also queued after every successful Google import).
Schedule::command('keywords:refresh')->dailyAt('06:30')->withoutOverlapping()->onOneServer();

// Module 7: weekly refresh of competitor pages, their keywords (when a provider is connected) and the gap analysis.
Schedule::command('competitors:refresh')->weeklyOn(1, '07:30')->withoutOverlapping()->onOneServer();

// Module 9: queue due scheduled actions every minute and fail executions that never finished.
Schedule::command('actions:dispatch-due')->everyMinute()->withoutOverlapping();
// Module 11: monitoring and alerts. Snapshots first (they trigger the alert rules), then key pages and the regression guard.
Schedule::command('monitor:snapshot')->dailyAt('08:00')->withoutOverlapping()->onOneServer();
Schedule::command('monitor:check-key-pages')->dailyAt('08:30')->withoutOverlapping()->onOneServer();
Schedule::command('monitor:recheck-actions')->dailyAt('09:00')->withoutOverlapping()->onOneServer();
Schedule::command('monitor:evaluate-alerts')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('verification:run-due')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('alerts:send-digests')->dailyAt('07:00')->withoutOverlapping()->onOneServer();
Schedule::command('alerts:prune')->weeklyOn(0, '04:30')->withoutOverlapping()->onOneServer();

// Module 12: scheduled reports, report retention and a nightly safety-net refresh of the dashboard summaries.
Schedule::command('reports:run-scheduled')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('reports:prune')->dailyAt('04:45')->withoutOverlapping()->onOneServer();
Schedule::command('dashboard:refresh')->dailyAt('09:30')->withoutOverlapping()->onOneServer();
