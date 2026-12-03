<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CrawlStatus;
use App\Models\Crawl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CrawlPrune extends Command
{
    protected $signature = 'crawl:prune {--days= : Archive crawls finished more than this many days ago}';

    protected $description = 'Delete the raw page rows of old crawls (the crawl record, scores and issue summaries stay)';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('seo.retention.crawl_archive_days'));

        // The newest completed crawl of every project is always kept.
        $latest = Crawl::query()->where('status', CrawlStatus::Completed->value)
            ->selectRaw('MAX(id) as id')->groupBy('project_id')->pluck('id');

        $crawls = Crawl::query()
            ->whereNull('archived_at')->whereNotNull('finished_at')->where('finished_at', '<', now()->subDays($days))
            ->whereNotIn('id', $latest)->get();

        foreach ($crawls as $crawl) {
            // Chunked deletes; page_links and page_images follow through their foreign keys.
            do {
                $deleted = DB::table('pages')->where('crawl_id', $crawl->id)->limit(1000)->delete();
            } while ($deleted > 0);
            DB::table('sitemap_entries')->where('crawl_id', $crawl->id)->delete();
            Crawl::whereKey($crawl->id)->update(['archived_at' => now()]);
        }

        $this->info("Archived {$crawls->count()} crawl(s).");

        return self::SUCCESS;
    }
}
