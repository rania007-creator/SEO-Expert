<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Contracts\HttpFetcher;
use App\Enums\CrawlStatus;
use App\Events\CrawlCompleted;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use App\Models\SitemapEntry;
use App\Services\Audit\AuditLogger;
use App\Support\Sleeper;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Polite breadth-first crawler (guide M2.8). Safety properties:
 *  - only verified projects, only the project's own site, never a private address (SsrfGuard on every request),
 *  - robots.txt is obeyed for every request including redirect hops, with a delay between requests,
 *  - every batch of pages is committed as it is crawled, so a retry resumes instead of starting over,
 *  - one page failing never aborts the crawl, a cancelled crawl keeps its partial results.
 */
class CrawlerService
{
    /** Binary/asset extensions that are recorded as links but never fetched. */
    private const NOT_FETCHED = '/\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|css|js|mjs|map|woff2?|ttf|otf|eot|mp[34]|webm|mov|avi|zip|gz|tar|rar|7z|exe|dmg|iso)$/i';

    private const MAX_QUEUE = 200000;

    public function __construct(
        private HttpFetcher $fetcher,
        private SsrfGuard $guard,
        private PageParser $parser,
        private SitemapReader $sitemaps,
        private LinkGraph $graph,
        private Sleeper $sleeper,
        private AuditLogger $audit,
    ) {}

    /** Run (or resume) a crawl to completion. Throws on unexpected failures so the queue retries and then calls markFailed(). */
    public function run(Crawl $crawl): void
    {
        $crawl->refresh();
        if ($crawl->status === CrawlStatus::Cancelled) {
            $this->releaseLock($crawl);

            return;
        }

        $project = $crawl->project;
        if (! $project->isVerified()) {
            $this->markFailed($crawl, 'The website is not verified. Verify ownership before crawling.');

            return;
        }
        try {
            $this->guard->assertSafe($project->base_url);
        } catch (UnsafeUrlException $e) {
            $this->markFailed($crawl, $e->getMessage());

            return;
        }

        Crawl::whereKey($crawl->id)->update(['status' => CrawlStatus::Running->value, 'started_at' => $crawl->started_at ?? now()]);
        $crawl->refresh();

        $state = new CrawlState(
            maxPages: max(1, min((int) $crawl->config('max_pages', config('seo.crawler.default_pages')), (int) config('seo.crawler.max_pages'))),
            maxDepth: max(0, min((int) $crawl->config('max_depth', config('seo.crawler.default_depth')), (int) config('seo.crawler.max_depth'))),
            delayMs: max(0, (int) config('seo.crawler.delay_ms')),
            batchSize: max(1, (int) config('seo.crawler.batch_size')),
        );

        $robots = $this->loadRobots($crawl, $project, $state);
        $sitemapUrls = $this->loadSitemap($crawl, $project, $robots, (bool) $crawl->config('include_sitemap', true));
        // robots.txt and sitemap were requests too: the first page request must already wait one delay.
        $state->requested = true;
        $this->buildFrontier($crawl, $project, $state, $sitemapUrls);

        $this->crawlLoop($crawl, $project, $state, $robots);

        $crawl->refresh();
        if ($crawl->status === CrawlStatus::Cancelled) {
            $this->saveProgress($crawl, $state, finished: true);
            $this->releaseLock($crawl, finished: true);

            return;
        }

        $this->graph->process($crawl);
        $this->saveProgress($crawl, $state, finished: true);

        $updated = Crawl::whereKey($crawl->id)->where('status', '!=', CrawlStatus::Cancelled->value)->update([
            'status' => CrawlStatus::Completed->value, 'finished_at' => now(), 'progress_pct' => 100, 'queue_size' => 0, 'active_project_id' => null,
        ]);
        if ($updated === 0) {
            $this->releaseLock($crawl, finished: true);

            return;
        }

        $crawl->refresh();
        $this->audit->log('crawl.completed', $project, [], [
            'pages_crawled' => $crawl->pages_crawled, 'errors' => $crawl->errors_count,
        ], ['crawl_id' => $crawl->id], subject: $crawl);

        CrawlCompleted::dispatch($crawl);
    }

    /** Terminal failure with a reason shown to the user. Safe to call more than once. */
    public function markFailed(Crawl $crawl, string $reason): void
    {
        $changed = Crawl::whereKey($crawl->id)->whereIn('status', [CrawlStatus::Queued->value, CrawlStatus::Running->value])->update([
            'status' => CrawlStatus::Failed->value, 'error_message' => mb_substr($reason, 0, 1000), 'finished_at' => now(), 'active_project_id' => null,
        ]);
        if ($changed === 0) {
            return;
        }
        $crawl->refresh();
        $this->audit->logSafely('crawl.failed', $crawl->project, [], ['reason' => $reason], ['crawl_id' => $crawl->id], subject: $crawl);
    }

    // ---------------------------------------------------------------- robots + sitemap

    private function loadRobots(Crawl $crawl, Project $project, CrawlState $state): RobotsTxt
    {
        if (! config('seo.crawler.respect_robots')) {
            $this->recordFacts($crawl, ['robots' => 'skipped']);

            return RobotsTxt::allowAll();
        }

        $result = $this->fetcher->fetch(rtrim($project->base_url, '/').'/robots.txt', new FetchOptions(
            allowHop: fn (string $next) => UrlNormalizer::isInternal($next, $project->domain),
        ));

        if ($result->failed() || ($result->status !== null && $result->status >= 500)) {
            $crawl->addWarning('robots.txt could not be read (server error); crawling continues carefully with a longer delay.');
            $crawl->save();
            $this->recordFacts($crawl, ['robots' => 'unreachable']);
            $state->delayMs = max($state->delayMs * 2, 1000);

            return RobotsTxt::allowAll('robots.txt unreachable');
        }
        if ($result->status !== 200) {
            $this->recordFacts($crawl, ['robots' => 'missing']);

            return RobotsTxt::allowAll();
        }
        $this->recordFacts($crawl, ['robots' => 'found']);

        $robots = RobotsTxt::parse($result->body, (string) config('seo.crawler.user_agent'));
        if ($robots->crawlDelay() !== null) {
            $wanted = (int) round($robots->crawlDelay() * 1000);
            $state->delayMs = max($state->delayMs, min($wanted, (int) config('seo.crawler.max_crawl_delay_ms')));
        }

        return $robots;
    }

    /** @return list<string> sitemap URLs that are crawl seeds */
    private function loadSitemap(Crawl $crawl, Project $project, RobotsTxt $robots, bool $include): array
    {
        if (! $include) {
            $this->recordFacts($crawl, ['sitemap_checked' => false, 'sitemap_urls' => 0]);

            return [];
        }

        // Resuming: the entries were stored by the first attempt.
        if ($crawl->sitemapEntries()->exists()) {
            return $crawl->sitemapEntries()->orderBy('id')->pluck('url')->all();
        }

        $base = rtrim($project->base_url, '/');
        $locations = array_values(array_unique([$base.'/sitemap.xml', ...$robots->sitemaps()]));
        $result = $this->sitemaps->read($locations, $project->domain);

        foreach (array_chunk($result->entries, 1000) as $chunk) {
            SitemapEntry::query()->insertOrIgnore(array_map(fn (array $e) => [
                'crawl_id' => $crawl->id, 'url' => $e['url'], 'url_hash' => UrlNormalizer::hash($e['url']), 'lastmod' => $e['lastmod'],
            ], $chunk));
        }
        foreach ($result->warnings as $warning) {
            $crawl->addWarning($warning);
        }
        $crawl->save();
        $this->recordFacts($crawl, ['sitemap_checked' => true, 'sitemap_urls' => count($result->entries)]);

        return array_column($result->entries, 'url');
    }

    /** Site-wide facts for the audit (Module 3): robots.txt state, whether a sitemap was looked for and found. */
    private function recordFacts(Crawl $crawl, array $facts): void
    {
        $crawl->site_facts = array_merge($crawl->site_facts ?? [], $facts);
        Crawl::whereKey($crawl->id)->update(['site_facts' => json_encode($crawl->site_facts)]);
    }

    // ---------------------------------------------------------------- frontier

    /** @param list<string> $sitemapUrls */
    private function buildFrontier(Crawl $crawl, Project $project, CrawlState $state, array $sitemapUrls): void
    {
        // Pages saved by an earlier attempt are never fetched again.
        foreach (DB::table('pages')->where('crawl_id', $crawl->id)->select('url_hash', 'blocked_by_robots')->cursor() as $row) {
            $state->visited[$row->url_hash] = true;
            if (! $row->blocked_by_robots) {
                $state->crawled++;
            }
        }
        $state->errors = (int) $crawl->errors_count;

        $home = UrlNormalizer::normalize(rtrim($project->base_url, '/').'/');
        if ($home !== null) {
            $this->enqueue($state, $home, 0);
        }
        // Sitemap-only URLs are crawled last, at depth 1 unless a link reveals a different depth first.
        if ($state->maxDepth >= 1) {
            foreach ($sitemapUrls as $url) {
                $state->seeds->enqueue([$url, UrlNormalizer::hash($url), 1]);
            }
        }

        if ($state->visited !== []) {
            // Links found on saved pages whose targets were not crawled yet.
            DB::table('page_links as l')->join('pages as p', 'p.id', '=', 'l.from_page_id')
                ->where('l.crawl_id', $crawl->id)->where('l.is_internal', 1)->where('p.depth', '<', $state->maxDepth)
                ->orderBy('l.id')->select('l.to_url', 'p.depth')
                ->chunk(5000, function ($rows) use ($state) {
                    foreach ($rows as $row) {
                        $this->enqueue($state, $row->to_url, $row->depth + 1);
                    }
                });
            // Redirect targets that were never crawled.
            foreach (DB::table('pages')->where('crawl_id', $crawl->id)->whereBetween('status_code', [300, 399])->whereNotNull('final_url')->cursor() as $row) {
                $final = UrlNormalizer::normalize($row->final_url);
                if ($final !== null && UrlNormalizer::isInternal($final, $project->domain)) {
                    $this->enqueue($state, $final, $row->depth);
                }
            }
        }
    }

    private function enqueue(CrawlState $state, string $url, int $depth): void
    {
        $hash = UrlNormalizer::hash($url);
        if ($depth > $state->maxDepth || isset($state->visited[$hash]) || isset($state->queued[$hash]) || $state->queue->count() >= self::MAX_QUEUE) {
            return;
        }
        $state->queued[$hash] = true;
        $state->queue->enqueue([$url, $hash, $depth]);
    }

    // ---------------------------------------------------------------- main loop

    private function crawlLoop(Crawl $crawl, Project $project, CrawlState $state, RobotsTxt $robots): void
    {
        $respectRobots = (bool) config('seo.crawler.respect_robots');
        $sinceBatch = 0;
        $open = false;

        try {
            DB::beginTransaction();
            $open = true;

            while ($state->hasWork() && $state->crawled < $state->maxPages) {
                [$url, $hash, $depth] = ! $state->queue->isEmpty() ? $state->queue->dequeue() : $state->seeds->dequeue();
                unset($state->queued[$hash]);
                if (isset($state->visited[$hash])) {
                    continue;
                }
                $state->visited[$hash] = true;

                if ($respectRobots && ! $robots->isUrlAllowed($url)) {
                    $this->storeBlocked($crawl, $project, $url, $hash, $depth);
                } else {
                    try {
                        $this->crawlUrl($crawl, $project, $state, $robots, $url, $hash, $depth);
                    } catch (Throwable $e) {
                        // One bad page never stops the crawl.
                        report($e);
                        $state->errors++;
                        $state->crawled++;
                        $this->storeFailure($crawl, $project, $url, $hash, $depth, 'processing_error');
                    }
                }

                if (++$sinceBatch >= $state->batchSize) {
                    DB::commit();
                    $open = false;
                    $sinceBatch = 0;
                    $this->saveProgress($crawl, $state);
                    if ($this->isCancelled($crawl)) {
                        return;
                    }
                    DB::beginTransaction();
                    $open = true;
                }
            }

            DB::commit();
            $open = false;
            $this->saveProgress($crawl, $state);
        } catch (Throwable $e) {
            // The uncommitted batch is rolled back; a retry rebuilds its state from the saved pages and resumes.
            if ($open) {
                DB::rollBack();
            }

            throw $e;
        }
    }

    private function crawlUrl(Crawl $crawl, Project $project, CrawlState $state, RobotsTxt $robots, string $url, string $hash, int $depth): void
    {
        $result = $state->prefetched[$hash] ?? null;
        unset($state->prefetched[$hash]);

        if ($result === null) {
            $this->pause($state);
            $result = $this->fetcher->fetch($url, new FetchOptions(
                allowHop: function (string $next) use ($project, $robots, $state): bool {
                    if (! UrlNormalizer::isInternal($next, $project->domain)) {
                        return false;
                    }
                    if (config('seo.crawler.respect_robots') && ! $robots->isUrlAllowed($next)) {
                        return false;
                    }
                    $this->pause($state);

                    return true;
                },
            ));
        }

        $state->crawled++;
        $attributes = $this->baseAttributes($crawl, $project, $url, $hash, $depth) + ['fetched_at' => now()];

        // ---- redirected: the requested URL gets its own row, the target is crawled as its own page.
        if ($result->redirectPath !== []) {
            $attributes += [
                'status_code' => $result->redirectPath[0]['status'],
                'redirect_path' => $result->redirectPath,
                'final_url' => mb_substr($result->finalUrl, 0, 2000),
                'response_time_ms' => $result->responseTimeMs,
                'fetch_error' => $result->error !== null && $result->error !== FetchResult::ERR_REDIRECT_BLOCKED ? $result->error : null,
            ];
            if ($attributes['fetch_error'] !== null) {
                $state->errors++;
            }
            $this->savePage($attributes, null);

            $final = UrlNormalizer::normalize($result->finalUrl);
            if ($result->error === null && $final !== null) {
                $finalHash = UrlNormalizer::hash($final);
                if (! isset($state->visited[$finalHash]) && ! isset($state->queued[$finalHash])) {
                    // The body belongs to the final URL: keep it so that page is not requested a second time.
                    $copy = clone $result;
                    $copy->requestedUrl = $final;
                    $copy->redirectPath = [];
                    $state->prefetched[$finalHash] = $copy;
                    $this->enqueue($state, $final, $depth);
                }
            }

            return;
        }

        // ---- transport failure (timeout, refused, blocked address...)
        if ($result->failed() || $result->status === null) {
            $state->errors++;
            $this->savePage($attributes + ['fetch_error' => $result->error ?? 'connection_failed'], null);

            return;
        }

        $attributes += [
            'status_code' => $result->status,
            'content_type' => $result->contentType !== null ? mb_substr($result->contentType, 0, 191) : null,
            'size_bytes' => $result->sizeBytes,
            'response_time_ms' => $result->responseTimeMs,
            'x_robots_tag' => ($x = $result->header('x-robots-tag')) !== null ? mb_substr(mb_strtolower($x), 0, 191) : null,
        ];
        if ($result->status >= 400) {
            $state->errors++;
        }

        $parsed = null;
        if ($result->ok() && $result->isHtml()) {
            try {
                $parsed = $this->parser->parse($result->body, $result->finalUrl, $project->domain);
                $attributes = array_merge($attributes, $this->parsedAttributes($parsed, $attributes, $url));
            } catch (Throwable $e) {
                report($e);
                $state->errors++;
                $attributes['fetch_error'] = 'parse_error';
            }
        }

        $this->savePage($attributes, $parsed);

        if ($parsed !== null && $depth < $state->maxDepth) {
            foreach ($parsed->links as $link) {
                if ($link['is_internal'] && ! preg_match(self::NOT_FETCHED, (string) parse_url($link['to_url'], PHP_URL_PATH))) {
                    $this->enqueue($state, $link['to_url'], $depth + 1);
                }
            }
        }
    }

    /** @return array<string, mixed> */
    private function baseAttributes(Crawl $crawl, Project $project, string $url, string $hash, int $depth): array
    {
        return [
            'crawl_id' => $crawl->id, 'project_id' => $project->id, 'url' => $url, 'url_hash' => $hash, 'normalized_url' => $url,
            'depth' => $depth, 'is_indexable' => false, 'blocked_by_robots' => false,
        ];
    }

    /** @return array<string, mixed> */
    private function parsedAttributes(ParsedPage $p, array $row, string $url): array
    {
        $noindex = (bool) preg_match('/\b(noindex|none)\b/', ($p->robotsMeta ?? '').' '.($row['x_robots_tag'] ?? ''));
        $selfCanonical = $p->canonicalUrl === null || $p->canonicalUrl === $url;

        return [
            'title' => $p->title, 'meta_description' => $p->metaDescription, 'h1_count' => count($p->h1), 'h1' => $p->h1,
            'headings' => $p->headings, 'canonical_url' => $p->canonicalUrl, 'robots_meta' => $p->robotsMeta !== null ? mb_substr($p->robotsMeta, 0, 191) : null,
            'is_indexable' => ! $noindex && $selfCanonical, 'word_count' => $p->wordCount, 'content_hash' => $p->contentHash,
            'text_excerpt' => $p->textExcerpt, 'schema_types' => $p->schemaTypes, 'has_viewport' => $p->hasViewport, 'lang' => $p->lang,
            'has_open_graph' => $p->hasOpenGraph, 'scripts_count' => $p->scriptsCount, 'stylesheets_count' => $p->stylesheetsCount,
            'images_count' => $p->imagesCount, 'mixed_content_count' => $p->mixedContentCount, 'meta_refresh_url' => $p->metaRefreshUrl,
            'shingle_signature' => $p->shingleSignature, 'readability' => $p->readability, 'intro_text' => $p->introText,
        ];
    }

    /** Saves one page with its links and images in a savepoint, so a storage error only loses this page. */
    private function savePage(array $attributes, ?ParsedPage $parsed): void
    {
        DB::transaction(function () use ($attributes, $parsed) {
            $page = Page::create($attributes);
            if ($parsed === null) {
                return;
            }

            foreach (array_chunk($parsed->links, 500) as $chunk) {
                DB::table('page_links')->insert(array_map(fn (array $l) => [
                    'crawl_id' => $page->crawl_id, 'from_page_id' => $page->id, 'to_url' => $l['to_url'],
                    'to_url_hash' => UrlNormalizer::hash($l['to_url']), 'is_internal' => $l['is_internal'],
                    'anchor_text' => $l['anchor_text'], 'rel' => $l['rel'], 'is_nofollow' => $l['is_nofollow'],
                    'had_tracking_params' => $l['had_tracking_params'],
                ], $chunk));
            }
            foreach (array_chunk($parsed->images, 500) as $chunk) {
                DB::table('page_images')->insert(array_map(fn (array $i) => [
                    'page_id' => $page->id, 'src' => $i['src'], 'alt' => $i['alt'], 'has_alt' => $i['has_alt'],
                    'width' => $i['width'], 'height' => $i['height'],
                ], $chunk));
            }
        });
    }

    private function storeBlocked(Crawl $crawl, Project $project, string $url, string $hash, int $depth): void
    {
        $this->savePage(array_merge($this->baseAttributes($crawl, $project, $url, $hash, $depth), ['blocked_by_robots' => true]), null);
    }

    private function storeFailure(Crawl $crawl, Project $project, string $url, string $hash, int $depth, string $code): void
    {
        try {
            $this->savePage($this->baseAttributes($crawl, $project, $url, $hash, $depth) + ['fetch_error' => $code, 'fetched_at' => now()], null);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ---------------------------------------------------------------- bookkeeping

    private function pause(CrawlState $state): void
    {
        if ($state->requested) {
            $this->sleeper->sleepMs($state->delayMs);
        }
        $state->requested = true;
    }

    private function isCancelled(Crawl $crawl): bool
    {
        // value() applies the model cast, so the status comes back as the enum.
        $status = Crawl::whereKey($crawl->id)->value('status');

        return $status === CrawlStatus::Cancelled || $status === CrawlStatus::Cancelled->value;
    }

    /** Counters only: the status column is never written here, so a concurrent cancel cannot be overwritten. */
    private function saveProgress(Crawl $crawl, CrawlState $state, bool $finished = false): void
    {
        $found = count($state->visited) + $state->pending();
        $target = max(1, min($state->maxPages, $found));
        $pct = $finished ? 100 : min(99, (int) floor($state->crawled / $target * 100));

        Crawl::whereKey($crawl->id)->update([
            'pages_found' => $found, 'pages_crawled' => $state->crawled, 'queue_size' => $state->pending(),
            'errors_count' => $state->errors, 'progress_pct' => $pct, 'updated_at' => now(),
        ]);
    }

    private function releaseLock(Crawl $crawl, bool $finished = false): void
    {
        $values = ['active_project_id' => null];
        if ($finished) {
            $values['finished_at'] = now();
        }
        Crawl::whereKey($crawl->id)->update($values);
    }
}
