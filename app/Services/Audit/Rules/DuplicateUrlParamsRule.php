<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use Illuminate\Support\Facades\DB;

class DuplicateUrlParamsRule extends AbstractRule
{
    public function code(): string
    {
        return 'DUPLICATE_URL_PARAMS';
    }

    public function title(): string
    {
        return 'Same page reachable with different URL parameters';
    }

    public function explanation(): string
    {
        return 'The same content can be opened with several addresses that only differ by parameters (for example ?utm_source=... or ?sort=...).';
    }

    public function whyItMatters(): string
    {
        return 'Search engines see duplicates, split ranking signals between them, and waste crawl time.';
    }

    public function howToFix(): array
    {
        return [
            'Link internally to the clean address without tracking parameters.',
            'Add a canonical tag pointing to the clean address on every variant.',
            'Use Google Search Console or server rules to tell search engines which parameters to ignore.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        // (a) Internal links that carry tracking parameters, per target page.
        $tracked = DB::table('page_links as l')->join('pages as f', 'f.id', '=', 'l.from_page_id')->leftJoin('pages as t', 't.id', '=', 'l.to_page_id')
            ->where('l.crawl_id', $ctx->crawl->id)->where('l.is_internal', true)->where('l.had_tracking_params', true)
            ->groupBy('l.to_url_hash', 'l.to_url', 't.id')
            ->select('l.to_url_hash as url_hash', 'l.to_url as url', 't.id', DB::raw('COUNT(*) AS link_count'), DB::raw('MIN(f.url) AS example_from'))
            ->orderBy('l.to_url_hash');

        foreach ($tracked->cursor() as $row) {
            yield $this->forPage($row, [
                'current' => $row->link_count.' link(s) with tracking parameters', 'expected' => 'links without tracking parameters',
                'details' => 'For example from '.$row->example_from.'. The crawler treats them as one page; visitors and search engines may not.',
                'link_count' => (int) $row->link_count, 'example_from' => $row->example_from,
            ], 'tracking-links');
        }

        // (b) Query-string variants with the same content as another address that only differs by its parameters.
        $variants = DB::table('pages as p')->join('pages as o', fn ($j) => $j->on('o.crawl_id', '=', 'p.crawl_id')->on('o.content_hash', '=', 'p.content_hash')->whereColumn('o.url_hash', '!=', 'p.url_hash'))
            ->where('p.crawl_id', $ctx->crawl->id)->where('p.blocked_by_robots', false)->whereBetween('p.status_code', [200, 299])
            ->where('p.url', 'like', '%?%')->whereNotNull('p.content_hash')
            ->whereRaw("SUBSTRING_INDEX(o.url, '?', 1) = SUBSTRING_INDEX(p.url, '?', 1)")
            ->groupBy('p.id', 'p.url', 'p.url_hash')->select('p.id', 'p.url', 'p.url_hash', DB::raw('MIN(o.url) AS same_as'))->orderBy('p.id');

        foreach ($variants->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $this->clip($page->url, 500), 'expected' => 'one address for this content',
                'details' => 'Same content as '.$page->same_as.'.', 'same_as' => $page->same_as,
            ], 'param-variant');
        }
    }
}
