<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Enums\CrawlStatus;
use App\Enums\CrawlTrigger;
use App\Exceptions\CrawlAlreadyRunningException;
use App\Exceptions\CrawlNotAllowedException;
use App\Jobs\Crawler\RunCrawlJob;
use App\Models\Crawl;
use App\Models\Project;
use App\Models\User;
use App\Services\Access\PlanLimits;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;

/** Creates a crawl (taking the per-project lock) and queues it. The only way a crawl is started. */
class CrawlStarter
{
    public function __construct(private SsrfGuard $guard, private AuditLogger $audit, private CrawlerService $crawler, private PlanLimits $limits) {}

    /**
     * @param  array{max_pages?: int|string|null, max_depth?: int|string|null, include_sitemap?: bool|null}  $options
     *
     * @throws CrawlNotAllowedException
     * @throws CrawlAlreadyRunningException
     */
    public function start(Project $project, ?User $user, array $options = [], CrawlTrigger $trigger = CrawlTrigger::Manual): Crawl
    {
        if ($user?->is_super_admin) {
            throw new CrawlNotAllowedException('Super Admin accounts cannot start crawls.');
        }
        if ($project->deactivated_at !== null) {
            throw new CrawlNotAllowedException('This project was deactivated by a platform administrator.');
        }
        if (! $project->isVerified()) {
            throw new CrawlNotAllowedException('The website is not verified. Verify ownership before crawling.');
        }
        try {
            $this->guard->assertSafe($project->base_url);
        } catch (UnsafeUrlException $e) {
            throw new CrawlNotAllowedException($e->getMessage());
        }

        $this->recoverStaleCrawls($project);

        $maxPagesCap = $this->pageCap($project);
        $maxDepthCap = (int) config('seo.crawler.max_depth');
        $config = [
            'max_pages' => max(1, min((int) ($options['max_pages'] ?? config('seo.crawler.default_pages')), $maxPagesCap)),
            'max_depth' => max(0, min((int) ($options['max_depth'] ?? config('seo.crawler.default_depth')), $maxDepthCap)),
            'include_sitemap' => (bool) ($options['include_sitemap'] ?? true),
            // Fixed by the platform, shown for transparency; the user cannot switch robots.txt off.
            'respect_robots' => true,
            'user_agent' => (string) config('seo.crawler.user_agent'),
            'delay_ms' => (int) config('seo.crawler.delay_ms'),
        ];

        try {
            $crawl = Crawl::create([
                'project_id' => $project->id,
                'started_by' => $user?->id,
                'status' => CrawlStatus::Queued,
                'trigger' => $trigger,
                'active_project_id' => $project->id,
                'config_snapshot' => $config,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new CrawlAlreadyRunningException;
        }

        $this->audit->log('crawl.started', $project, [], [
            'max_pages' => $config['max_pages'], 'max_depth' => $config['max_depth'], 'trigger' => $trigger->value,
        ], ['crawl_id' => $crawl->id], subject: $crawl, actor: $user);

        RunCrawlJob::dispatch($crawl->id);

        return $crawl;
    }

    /** The most pages a crawl of this project may fetch: the platform cap, lowered by the plan of the project's owner (Module A1). */
    public function pageCap(Project $project): int
    {
        $cap = (int) config('seo.crawler.max_pages');
        $plan = $this->limits->pageCapFor($project);

        return $plan === null ? $cap : max(1, min($cap, $plan));
    }

    /** A crawl whose worker died without ever calling failed() must not block the project forever. */
    private function recoverStaleCrawls(Project $project): void
    {
        $stale = Crawl::query()
            ->where('project_id', $project->id)
            ->whereIn('status', [CrawlStatus::Queued->value, CrawlStatus::Running->value])
            ->where('updated_at', '<', now()->subMinutes((int) config('seo.crawler.stale_after_minutes')))
            ->get();

        foreach ($stale as $crawl) {
            $this->crawler->markFailed($crawl, 'The crawl did not finish in time and was stopped.');
        }
    }
}
