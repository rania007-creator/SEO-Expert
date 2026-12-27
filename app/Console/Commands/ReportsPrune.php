<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Report;
use App\Services\Reports\ReportService;
use Illuminate\Console\Command;

/** Deletes reports (and their PDF files) older than seo.reports.retention_days (guide M12.5). Daily. */
class ReportsPrune extends Command
{
    protected $signature = 'reports:prune {--days= : Override the retention in days}';

    protected $description = 'Delete generated reports and their files after the retention period';

    public function handle(ReportService $reports): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('seo.reports.retention_days', 365)));
        $n = 0;
        Report::query()->where('created_at', '<', now()->subDays($days))->orderBy('id')->chunkById(200, function ($chunk) use ($reports, &$n) {
            foreach ($chunk as $report) {
                $reports->deleteFile($report);
                $report->delete();
                $n++;
            }
        });
        $this->info("Deleted {$n} report(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
