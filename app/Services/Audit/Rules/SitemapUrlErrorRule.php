<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use Illuminate\Support\Facades\DB;

class SitemapUrlErrorRule extends AbstractRule
{
    public function code(): string
    {
        return 'SITEMAP_URL_ERROR';
    }

    public function title(): string
    {
        return 'Sitemap lists a URL that is not a good page';
    }

    public function explanation(): string
    {
        return 'The sitemap lists an address that returns an error, redirects somewhere else or is set to noindex.';
    }

    public function whyItMatters(): string
    {
        return 'A sitemap should only list pages you want in search results. Bad entries waste crawl time and reduce trust in the sitemap.';
    }

    public function howToFix(): array
    {
        return [
            'Remove the address from the sitemap, or fix the page so it answers with status 200 and is indexable.',
            'If the sitemap is generated automatically, check the plugin settings so it skips redirected and noindex pages.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $query = DB::table('sitemap_entries as se')->join('pages as p', 'p.id', '=', 'se.page_id')
            ->where('se.crawl_id', $ctx->crawl->id)->where('se.crawled', true)
            ->select('p.id', 'p.url', 'p.url_hash', 'p.status_code', 'p.fetch_error', 'p.robots_meta', 'p.x_robots_tag')->orderBy('p.id');

        foreach ($query->cursor() as $page) {
            $noindex = (bool) preg_match('/\b(noindex|none)\b/', ($page->robots_meta ?? '').' '.($page->x_robots_tag ?? ''));
            $status = $page->status_code;
            if ($status === null) {
                $reason = 'could not be loaded ('.str_replace('_', ' ', (string) $page->fetch_error).')';
            } elseif ($status >= 400) {
                $reason = "returns status $status";
            } elseif ($status >= 300) {
                $reason = "redirects (status $status)";
            } elseif ($noindex) {
                $reason = 'is set to noindex';
            } else {
                continue;
            }

            yield $this->forPage($page, [
                'current' => $status ?? 'error', 'expected' => 200,
                'details' => "A sitemap URL $reason.",
            ]);
        }
    }
}
