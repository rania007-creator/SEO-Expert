<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Contracts\HttpFetcher;
use App\Models\Competitor;
use App\Models\CompetitorPage;
use App\Services\Crawler\FetchOptions;
use App\Services\Crawler\PageParser;
use App\Services\Crawler\RobotsTxt;
use App\Services\Crawler\SitemapReader;
use App\Services\Crawler\SsrfGuard;
use App\Services\Crawler\UnsafeUrlException;
use App\Services\Crawler\UrlNormalizer;
use App\Support\Sleeper;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Polite crawler for ONE competitor site (guide M7.3). It reuses the Module 2 pieces (HttpFetcher, SsrfGuard, RobotsTxt, SitemapReader, PageParser)
 * and adds hard limits: at most 50 pages, depth 2, at least one second between requests (more when robots.txt asks for it), public pages only,
 * no cookies or logins, robots.txt obeyed on every request and every redirect hop, redirects never leave the competitor's own site.
 * Only the title, headings, a 500-character summary, the word count, schema types, link count and topic terms are stored; never a page body.
 * A failure never throws: the competitor's crawl status and note say what happened, and other competitors are unaffected.
 */
class CompetitorCrawler
{
    private const NOT_FETCHED = '/\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|css|js|mjs|map|woff2?|ttf|otf|eot|mp[34]|webm|mov|avi|zip|gz|tar|rar|7z|exe|dmg|iso|pdf|docx?|xlsx?|pptx?)$/i';

    public function __construct(
        private HttpFetcher $fetcher,
        private SsrfGuard $guard,
        private PageParser $parser,
        private SitemapReader $sitemaps,
        private TopicExtractor $topics,
        private Sleeper $sleeper,
    ) {}

    public function crawl(Competitor $competitor): void
    {
        $competitor->forceFill(['crawl_status' => 'running'])->save();
        try {
            $this->run($competitor);
        } catch (Throwable $e) {
            report($e);
            $competitor->forceFill(['crawl_status' => 'failed', 'note' => __('The crawl stopped because of an unexpected error. It will be tried again at the next refresh.')])->save();
        }
    }

    private function run(Competitor $competitor): void
    {
        $cfg = (array) config('seo.competitors.crawl');
        $base = rtrim($competitor->base_url, '/');
        $domain = $competitor->domain;

        try {
            $this->guard->assertSafe($base.'/');
        } catch (UnsafeUrlException $e) {
            $this->finish($competitor, 'failed', __('This address is not a public website, so it was not crawled.'), null);

            return;
        }

        $delayMs = max(1000, (int) $cfg['min_delay_ms']);
        $requests = 0;
        $wait = function () use (&$requests, &$delayMs): void {
            if ($requests > 0) {
                $this->sleeper->sleepMs($delayMs);
            }
            $requests++;
        };

        // robots.txt first. Anything but a clear answer (200 or 404) means we do not crawl: an unreachable robots.txt is not permission.
        $wait();
        $ownDomain = $competitor->project->domain;
        $hop = fn (string $next) => UrlNormalizer::isInternal($next, $domain);
        $robotsResult = $this->fetcher->fetch($base.'/robots.txt', new FetchOptions(maxBodyKb: 512, allowHop: $hop));
        if ($robotsResult->error === 'redirect_blocked' && UrlNormalizer::isInternal($robotsResult->finalUrl, $ownDomain)) {
            $this->finish($competitor, 'failed', __('This address redirects to your own website, so it was not crawled.'), null);

            return;
        }
        if ($robotsResult->failed() || $robotsResult->status === null || $robotsResult->status >= 500 || $robotsResult->error !== null) {
            $this->finish($competitor, 'failed', __('The site could not be reached or its robots.txt could not be read, so nothing was crawled. We try again at the next refresh.'), null);

            return;
        }
        $robots = $robotsResult->status === 200 ? RobotsTxt::parse($robotsResult->body, (string) config('seo.crawler.user_agent')) : RobotsTxt::allowAll();
        if ($robots->crawlDelay() !== null) {
            $delayMs = max($delayMs, min((int) round($robots->crawlDelay() * 1000), (int) $cfg['max_crawl_delay_ms']));
        }
        if (! $robots->isUrlAllowed($base.'/')) {
            $competitor->pages()->delete();   // what we may not read, we do not keep
            $this->finish($competitor, 'blocked', __('robots.txt disallows our crawler on this site, so no pages were read. We obey it and do not retry until the next refresh.'), 0);

            return;
        }

        // Sitemap URLs seed the queue (a few of them: a large sitemap is never read in full).
        $queue = [[$base.'/', 0]];
        $locations = $robots->sitemaps() ?: [$base.'/sitemap.xml'];
        $wait();
        $sitemap = $this->sitemaps->read(array_slice($locations, 0, 3), $domain);
        foreach (array_slice($sitemap->entries, 0, (int) $cfg['sitemap_seed']) as $entry) {
            $queue[] = [$entry['url'], 1];
        }

        $maxPages = max(1, min((int) $cfg['max_pages'], 50));
        $maxDepth = max(0, min((int) $cfg['max_depth'], 2));
        $started = Carbon::now();
        $seen = [];
        $stored = 0;
        $skippedByRobots = 0;
        $failures = 0;
        $limited = false;
        $docs = [];
        $maxRequests = $maxPages * 2;

        while ($queue !== []) {
            if ($stored >= $maxPages) {
                $limited = true;

                break;
            }
            if ($requests >= $maxRequests + 2) {
                break;
            }
            [$candidate, $depth] = array_shift($queue);
            $url = UrlNormalizer::normalize((string) $candidate);
            if ($url === null || isset($seen[$url]) || ! UrlNormalizer::isInternal($url, $domain) || preg_match(self::NOT_FETCHED, parse_url($url, PHP_URL_PATH) ?: '')) {
                continue;
            }
            $seen[$url] = true;
            if (! $robots->isUrlAllowed($url)) {
                $skippedByRobots++;

                continue;
            }

            $wait();
            $result = $this->fetcher->fetch($url, new FetchOptions(
                maxBodyKb: (int) $cfg['max_body_kb'],
                allowHop: fn (string $next) => $hop($next) && $robots->isUrlAllowed($next),
            ));
            if (! $result->ok() || ! $result->isHtml()) {
                $failures++;

                continue;
            }

            $final = UrlNormalizer::normalize($result->finalUrl) ?? $url;
            $seen[$final] = true;
            $page = $this->parser->parse($result->body, $final, $domain);
            if ($page->robotsMeta !== null && str_contains($page->robotsMeta, 'noindex')) {
                continue;   // a page the competitor keeps out of search does not compete for anything
            }

            $headings = array_slice(array_map(fn ($h) => ['level' => $h['level'], 'text' => mb_substr($h['text'], 0, 200)], $page->headings), 0, (int) config('seo.competitors.headings_per_page'));
            $terms = $this->topics->terms($page->title, $headings, $page->metaDescription, $page->textExcerpt, $page->lang);
            $internal = count(array_filter($page->links, fn ($l) => $l['is_internal']));
            CompetitorPage::updateOrCreate(['competitor_id' => $competitor->id, 'url_hash' => sha1($final)], [
                'url' => $final, 'title' => $page->title !== null ? mb_substr($page->title, 0, 500) : null, 'headings' => $headings, 'summary' => $page->textExcerpt,
                'word_count' => $page->wordCount, 'topics' => $terms, 'schema_types' => $page->schemaTypes, 'internal_links' => $internal, 'fetched_at' => Carbon::now(),
            ]);
            $stored++;
            if ($page->wordCount >= (int) config('seo.competitors.min_page_words') && trim((string) parse_url($final, PHP_URL_PATH), '/') !== '') {
                $docs[$final] = $terms;     // a home page or a thin page names the brand, not a topic
            }

            if ($depth < $maxDepth) {
                foreach ($page->links as $link) {
                    if ($link['is_internal'] && ! $link['is_nofollow']) {
                        $queue[] = [$link['to_url'], $depth + 1];
                    }
                }
            }
        }

        // Pages that were not seen this time no longer exist (or are no longer allowed): drop them so counts and gaps follow the live site.
        if ($stored > 0) {
            CompetitorPage::query()->where('competitor_id', $competitor->id)->where(fn ($q) => $q->whereNull('fetched_at')->orWhere('fetched_at', '<', $started))->delete();
        }

        $notes = [];
        if ($stored === 0) {
            $this->finish($competitor, $skippedByRobots > 0 ? 'blocked' : 'failed', $skippedByRobots > 0 ? __('robots.txt disallows our crawler here, so no pages were read. We obey it and do not retry until the next refresh.') : __('No public page could be read from this site.'), null);

            return;
        }
        if ($limited) {
            $notes[] = __('Crawl stopped at the :n-page limit.', ['n' => $maxPages]);
        }
        if ($skippedByRobots > 0) {
            $notes[] = __('robots.txt disallows our crawler on :n addresses, so only :p pages were read. We obey it and do not retry.', ['n' => $skippedByRobots, 'p' => $stored]);
        }
        if ($stored === 1 && $skippedByRobots === 0) {
            $notes[] = __('Only one public page was found (the rest sit behind a login, are not linked, or are not HTML).');
        }
        $vectors = $this->topics->tfidf($docs);
        $sum = TopicExtractor::sum(array_values($vectors));
        arsort($sum);
        $competitor->topics = array_slice(array_keys($sum), 0, (int) config('seo.competitors.topics_per_competitor'));
        $this->finish($competitor, $skippedByRobots > 0 && $stored <= 5 ? 'blocked' : 'completed', $notes === [] ? null : implode(' ', $notes), $stored);
    }

    /** @param int|null $pages null keeps the number of pages that are already stored (a failed crawl deletes nothing) */
    private function finish(Competitor $competitor, string $status, ?string $note, ?int $pages): void
    {
        $competitor->forceFill(['crawl_status' => $status, 'note' => $note, 'pages_found' => $pages ?? $competitor->pages()->count(), 'last_crawled_at' => Carbon::now()])->save();
    }
}
