<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CrawlStatus;
use App\Jobs\Audit\AnalyzeCrawlJob;
use App\Models\Crawl;
use App\Services\Audit\AuditRunner;
use Illuminate\Console\Command;

class AuditRun extends Command
{
    protected $signature = 'audit:run {crawl : Crawl id} {--queue : Dispatch the job to the queue instead of running now}';

    protected $description = 'Run (or re-run) the technical audit of a completed crawl';

    public function handle(AuditRunner $runner): int
    {
        $crawl = Crawl::find($this->argument('crawl'));
        if ($crawl === null) {
            $this->error('Crawl not found.');

            return self::FAILURE;
        }
        if ($crawl->status !== CrawlStatus::Completed) {
            $this->error('Only a completed crawl can be analysed (this one is '.$crawl->status->value.').');

            return self::FAILURE;
        }

        if ($this->option('queue')) {
            AnalyzeCrawlJob::dispatch($crawl->id);
            $this->info("Audit of crawl #{$crawl->id} queued.");

            return self::SUCCESS;
        }

        $score = $runner->run($crawl);
        $this->info("Audit of crawl #{$crawl->id} done. Health score: ".($score->overall ?? 'n/a').'; open issues: '.($score->counts['open'] ?? 0).'.');

        return self::SUCCESS;
    }
}
