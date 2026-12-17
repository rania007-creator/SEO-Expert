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
