<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use Illuminate\Support\Facades\DB;

class CanonicalTargetBrokenRule extends AbstractRule
{
    public function code(): string
    {
        return 'CANONICAL_TARGET_BROKEN';
    }

    public function title(): string
    {
        return 'Canonical points to a broken page';
    }

    public function explanation(): string
    {
        return 'The canonical tag names an address that does not exist or returns an error.';
    }

    public function whyItMatters(): string
    {
        return 'Search engines ignore a canonical that leads nowhere, or may drop this page altogether.';
    }

    public function howToFix(): array
    {
        return [
            'Correct the canonical tag so it points to a working address (usually the page itself).',
            'Check your SEO plugin or template for a wrong base URL.',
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
            ->select('p.id', 'p.url', 'p.url_hash', 'p.canonical_url', 't.id as target_id', 't.status_code as target_status', 't.fetch_error as target_error', 't.blocked_by_robots as target_blocked')
            ->orderBy('p.id');

        foreach ($query->cursor() as $page) {
            if ($page->target_id !== null) {
                if ($page->target_blocked) {
                    continue;
                }
                $status = $page->target_status ?? ($page->target_error !== null ? 0 : null);
                if ($status === null || ($status > 0 && $status < 400)) {
                    continue;
                }
            } else {
                $status = $ctx->probeStatus($page->canonical_url);
                if ($status === null || $status < 400) {
                    continue;
                }
            }

            yield $this->forPage($page, [
                'current' => $this->clip($page->canonical_url, 500), 'expected' => 'a working address',
                'details' => $status === 0 ? 'The canonical address could not be reached.' : "The canonical address answers with status $status.",
                'target_status' => $status === 0 ? null : $status,
            ]);
        }
    }
}
