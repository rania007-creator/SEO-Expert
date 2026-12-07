<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Enums\IssueSeverity;
use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class NoindexUnexpectedRule extends AbstractRule
{
    public function code(): string
    {
        return 'NOINDEX_UNEXPECTED';
    }

    public function title(): string
    {
        return 'Page set to noindex';
    }

    public function explanation(): string
    {
        return 'The page tells search engines not to show it in results (a noindex directive). This is a problem when you want the page found, for example when it is in your sitemap or linked from many pages.';
    }

    public function whyItMatters(): string
    {
        return 'A noindexed page can never bring visitors from search. If it is there by mistake you lose traffic without any error message.';
    }

    public function howToFix(): array
    {
        return [
            'Decide whether the page should appear in search results.',
            'If yes, remove the noindex from the robots meta tag or the X-Robots-Tag header (check SEO plugin and CMS settings).',
            'If no, remove the page from the sitemap and reduce internal links to it.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $linkedMin = max(1, (int) $ctx->threshold('noindex_linked_min'));

        $query = $ctx->crawledPages()->whereBetween('status_code', [200, 299])
            ->where(fn ($q) => $q->where('robots_meta', 'like', '%noindex%')->orWhere('x_robots_tag', 'like', '%noindex%')
                ->orWhere('robots_meta', 'like', '%none%')->orWhere('x_robots_tag', 'like', '%none%'));

        foreach ($query->orderBy('id')->cursor() as $page) {
            $directive = trim(($page->robots_meta ?? '').' '.($page->x_robots_tag ?? ''));
            if (! preg_match('/\b(noindex|none)\b/', $directive)) {
                continue;
            }

            $unexpected = $page->in_sitemap || $page->inbound_links >= $linkedMin;
            yield $this->forPage($page, [
                'current' => $directive, 'expected' => 'indexable',
                'details' => $unexpected
                    ? ($page->in_sitemap ? 'The page is listed in the sitemap but asks search engines not to index it.' : "The page is linked from {$page->inbound_links} pages but asks search engines not to index it.")
                    : 'The page is hidden from search engines. This is fine if it is intentional.',
                'in_sitemap' => (bool) $page->in_sitemap, 'inbound_links' => $page->inbound_links,
            ], '', $unexpected ? null : IssueSeverity::Info);
        }
    }
}
