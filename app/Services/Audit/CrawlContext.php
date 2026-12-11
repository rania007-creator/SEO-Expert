<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Contracts\HttpFetcher;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use App\Services\Crawler\FetchOptions;
use App\Services\Crawler\UrlNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read access to one crawl for the rules. Everything is a query builder, so rules iterate with cursor()/chunkById()
 * and never load a whole crawl into memory.
 */
class CrawlContext
{
    /** Columns rules need; the large text columns (headings, excerpt, ...) stay in the database. */
    public const PAGE_COLUMNS = [
        'id', 'crawl_id', 'url', 'url_hash', 'status_code', 'fetch_error', 'blocked_by_robots', 'content_type', 'response_time_ms',
        'size_bytes', 'depth', 'redirect_path', 'final_url', 'canonical_url', 'robots_meta', 'x_robots_tag', 'is_indexable',
        'word_count', 'in_sitemap', 'inbound_links', 'is_orphan', 'scripts_count', 'stylesheets_count', 'images_count',
        'mixed_content_count', 'has_viewport', 'title', 'meta_description', 'h1_count', 'content_hash', 'schema_types', 'target_keyword',
        'readability', 'lang',
    ];

    /** @var array<string, int|null> */
    private array $probed = [];

    private ?int $crawledCount = null;

    /** @param  array<string, int|float>  $thresholds */
    public function __construct(
        public readonly Crawl $crawl,
        public readonly Project $project,
        private array $thresholds,
        private ?HttpFetcher $fetcher = null,
    ) {}

    /** Default thresholds with the project's overrides applied (audit settings). */
    public static function thresholdsFor(Project $project): array
    {
        $values = (array) config('seo.rules.thresholds');
        $overrides = (array) ($project->settings['audit_thresholds'] ?? []);
        foreach (array_keys((array) config('seo.rules.overridable')) as $key) {
            if (isset($overrides[$key]) && is_numeric($overrides[$key])) {
                $values[$key] = (int) $overrides[$key];
            }
        }

        return $values;
    }

    public function threshold(string $key): int|float
    {
        return $this->thresholds[$key] ?? config('seo.rules.thresholds.'.$key, 0);
    }

    /**
     * All rows of this crawl, including pages blocked by robots.txt.
     *
     * @return Builder<Page>
     */
    public function pages(): Builder
    {
        return Page::query()->where('crawl_id', $this->crawl->id)->select(self::PAGE_COLUMNS);
    }

    /**
     * Pages that were requested (not blocked by robots.txt).
     *
     * @return Builder<Page>
     */
    public function crawledPages(): Builder
    {
        return $this->pages()->where('blocked_by_robots', false);
    }

    /**
     * Requested pages that answered 2xx with HTML.
     *
     * @return Builder<Page>
     */
    public function htmlPages(): Builder
    {
        return $this->crawledPages()->whereBetween('status_code', [200, 299])->where('content_type', 'like', '%html%');
    }

    /**
     * Requested HTML pages that search engines may index (not noindex, not canonical to another address). The on-page and
     * content rules judge these pages only.
     *
     * @return Builder<Page>
     */
    public function indexablePages(): Builder
    {
        return $this->htmlPages()->where('is_indexable', true);
    }

    /** Number of pages the share of affected pages is measured against. */
    public function crawledCount(): int
    {
        return $this->crawledCount ??= Page::query()->where('crawl_id', $this->crawl->id)->where('blocked_by_robots', false)->count();
    }

    public function links(): QueryBuilder
    {
        return DB::table('page_links')->where('crawl_id', $this->crawl->id);
    }

    public function sitemapEntries(): QueryBuilder
    {
        return DB::table('sitemap_entries')->where('crawl_id', $this->crawl->id);
    }

    public function siteFact(string $key, mixed $default = null): mixed
    {
        return $this->crawl->siteFact($key, $default);
    }

    /**
     * HTTP status of an internal URL that was not part of the crawl (for example a canonical target nobody links to).
     * Requested at most config('seo.audit.max_canonical_probes') times per analysis, through the guarded HttpFetcher.
     * Returns null when the status is unknown (external URL, limit reached, request failed).
     */
    public function probeStatus(string $url): ?int
    {
        if (array_key_exists($url, $this->probed)) {
            return $this->probed[$url];
        }
        if ($this->fetcher === null || ! UrlNormalizer::isInternal($url, $this->project->domain)
            || count($this->probed) >= (int) config('seo.audit.max_canonical_probes')) {
            return $this->probed[$url] = null;
        }

        try {
            $result = $this->fetcher->fetch($url, new FetchOptions(followRedirects: false, maxBodyKb: 1));

            return $this->probed[$url] = $result->failed() ? null : $result->status;
        } catch (Throwable $e) {
            report($e);

            return $this->probed[$url] = null;
        }
    }
}
