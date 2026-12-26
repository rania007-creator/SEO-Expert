<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Reports\ReportScheduler;
use Illuminate\Console\Command;

/** Creates the reports of the schedules that are due (guide M12.6). Every five minutes. */
class ReportsRunScheduled extends Command
{
    protected $signature = 'reports:run-scheduled';

    protected $description = 'Generate the scheduled reports that are due';

    public function handle(ReportScheduler $scheduler): int
    {
        $this->info('Scheduled reports created: '.$scheduler->runDue());

        return self::SUCCESS;
    }
}
