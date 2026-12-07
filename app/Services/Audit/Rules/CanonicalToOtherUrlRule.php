<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use Illuminate\Support\Facades\DB;

class CanonicalToOtherUrlRule extends AbstractRule
{
    public function code(): string
    {
        return 'CANONICAL_TO_OTHER_URL';
    }

    public function title(): string
    {
        return 'Canonical points to a different page';
    }

    public function explanation(): string
    {
        return 'The canonical tag of this page names another address as the "real" version, although the page has content of its own.';
    }

    public function whyItMatters(): string
    {
        return 'Search engines may ignore this page and only index the other one, so this page can never rank.';
    }

    public function howToFix(): array
    {
        return [
            'If the pages are true duplicates, keep the canonical and make sure only the preferred page is linked and in the sitemap.',
            'If this page should rank on its own, change its canonical to its own address.',
        ];
    }

    public function actionHint(): string
    {
        return 'canonical_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $query = DB::table('pages as p')->leftJoin('pages as t', fn ($j) => $j->on('t.crawl_id', '=', 'p.crawl_id')->whereRaw('t.url_hash = SHA1(p.canonical_url)'))
            ->where('p.crawl_id', $ctx->crawl->id)->where('p.blocked_by_robots', false)->whereBetween('p.status_code', [200, 299])
            ->where('p.content_type', 'like', '%html%')->whereNotNull('p.canonical_url')->whereRaw('SHA1(p.canonical_url) <> p.url_hash')
            ->where('p.word_count', '>=', (int) $ctx->threshold('canonical_min_words'))
            ->where(fn ($q) => $q->whereNull('t.id')->orWhere('t.status_code', '<', 400))
            ->select('p.id', 'p.url', 'p.url_hash', 'p.canonical_url', 'p.word_count', 't.id as target_id')
            ->orderBy('p.id');

        foreach ($query->cursor() as $page) {
            // A target that was not crawled is asked once; a broken one belongs to CANONICAL_TARGET_BROKEN.
            if ($page->target_id === null) {
                $status = $ctx->probeStatus($page->canonical_url);
                if ($status !== null && $status >= 400) {
                    continue;
                }
            }
            yield $this->forPage($page, [
                'current' => $this->clip($page->canonical_url, 500), 'expected' => $this->clip($page->url, 500),
                'details' => 'The page has '.$page->word_count.' words of its own but names another address as canonical.',
            ]);
        }
    }
}
