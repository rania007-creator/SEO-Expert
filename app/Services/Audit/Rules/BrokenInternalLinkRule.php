<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use Illuminate\Support\Facades\DB;

class BrokenInternalLinkRule extends AbstractRule
{
    public function code(): string
    {
        return 'BROKEN_INTERNAL_LINK';
    }

    public function title(): string
    {
        return 'Broken internal link';
    }

    public function explanation(): string
    {
        return 'One or more pages on your site link to an address of your own site that returns an error.';
    }

    public function whyItMatters(): string
    {
        return 'Visitors who click the link hit a dead end, and search engines waste time on links that lead nowhere.';
    }

    public function howToFix(): array
    {
        return [
            'Open the pages listed under "linking pages" in the evidence.',
            'Change the link so it points to a working page, or remove the link.',
            'If the target page moved, redirect the old address to the new one.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $samples = (int) config('seo.audit.evidence_samples');

        $targets = DB::table('page_links as l')->join('pages as t', 't.id', '=', 'l.to_page_id')
            ->where('l.crawl_id', $ctx->crawl->id)->where('l.is_internal', true)->where('t.blocked_by_robots', false)
            ->whereColumn('l.from_page_id', '!=', 't.id')
            ->where(fn ($q) => $q->where('t.status_code', '>=', 400)->orWhere(fn ($w) => $w->whereNull('t.status_code')->whereNotNull('t.fetch_error')))
            ->groupBy('t.id', 't.url', 't.url_hash', 't.status_code', 't.fetch_error')
            ->select('t.id', 't.url', 't.url_hash', 't.status_code', 't.fetch_error', DB::raw('COUNT(DISTINCT l.from_page_id) AS linking_pages'))
            ->orderBy('t.id');

        foreach ($targets->cursor() as $target) {
            $linking = DB::table('page_links as l')->join('pages as f', 'f.id', '=', 'l.from_page_id')
                ->where('l.to_page_id', $target->id)->where('l.from_page_id', '!=', $target->id)->where('l.crawl_id', $ctx->crawl->id)->where('l.is_internal', true)
                ->groupBy('f.id', 'f.url')->orderBy('f.id')->limit($samples)->get(['f.url', DB::raw('MIN(l.anchor_text) AS anchor_text')])
                ->map(fn ($r) => ['url' => $r->url, 'anchor' => $this->clip($r->anchor_text, 120)])->all();

            yield $this->forPage($target, [
                'current' => $target->status_code ?? str_replace('_', ' ', (string) $target->fetch_error),
                'expected' => 200,
                'details' => $target->linking_pages.' page(s) link to this address.',
                'linking_count' => (int) $target->linking_pages,
                'linking_pages' => $linking,
            ]);
        }
    }
}
