<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Monitoring\VerifyActionJob;
use App\Models\VerificationCheck;
use Illuminate\Console\Command;

/** Module 11: every 5 minutes, queue the live-page re-checks of executed changes that are due. */
class VerificationRunDue extends Command
{
    protected $signature = 'verification:run-due {--limit=200}';

    protected $description = 'Queue the due re-checks of executed changes';

    public function handle(): int
    {
        $ids = VerificationCheck::query()->where('status', 'pending')->where('scheduled_for', '<=', now())->orderBy('scheduled_for')
            ->limit(max(1, (int) $this->option('limit')))->pluck('id');
        foreach ($ids as $id) {
            VerifyActionJob::dispatch((int) $id);
        }
        $this->info('Queued '.count($ids).' re-check(s).');

        return self::SUCCESS;
    }
}
