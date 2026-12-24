<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Alert;
use App\Models\VerificationCheck;
use Illuminate\Console\Command;

/** Module 11 retention: resolved alerts and finished re-checks older than `seo.alerts.retention_days` are deleted (open alerts are kept). */
class AlertsPrune extends Command
{
    protected $signature = 'alerts:prune {--days= : Override seo.alerts.retention_days}';

    protected $description = 'Delete old resolved alerts and finished verification checks';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('seo.alerts.retention_days', 180)));
        $limit = now()->subDays($days);
        $alerts = 0;
        do {   // in chunks, so 10,000 old alerts do not lock the table
            $n = Alert::query()->where('status', 'resolved')->where('resolved_at', '<', $limit)->limit(1000)->delete();
            $alerts += $n;
        } while ($n > 0);
        $checks = VerificationCheck::query()->where('status', '!=', 'pending')->where('checked_at', '<', $limit)->delete();
        $this->info("Deleted {$alerts} alert(s) and {$checks} check(s).");

        return self::SUCCESS;
    }
}
