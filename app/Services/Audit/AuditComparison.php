<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\Crawl;
use App\Models\Issue;
use Illuminate\Support\Collection;

/** What changed in the audit since the crawl before: new, fixed and regressed issues (guide M3.7). */
class AuditComparison
{
    private const SAMPLE = 5;

    public function __construct(private AuditRunner $runner) {}

    /**
     * @return array{previous: Crawl, new: array{count: int, sample: Collection<int, Issue>}, fixed: array{count: int, sample: Collection<int, Issue>}, regressed: array{count: int, sample: Collection<int, Issue>}, scoreChange: int|null}|null
     */
    public function compare(Crawl $crawl): ?array
    {
        $previous = $this->runner->previousAnalysed($crawl);
        if ($previous === null) {
            return null;
        }

        $new = Issue::query()->where('crawl_id', $crawl->id)->where('is_regression', false)->whereColumn('first_seen_at', 'last_seen_at');
        $regressed = Issue::query()->where('crawl_id', $crawl->id)->where('is_regression', true);
        $fixed = Issue::query()->where('crawl_id', $previous->id)->where('status', 'fixed')->whereNotNull('fixed_at');

        $order = fn ($q) => $q->orderByRaw("FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')")->orderBy('id');
        $before = $previous->score?->overall;
        $now = $crawl->score?->overall;

        return [
            'previous' => $previous,
            'new' => ['count' => (clone $new)->count(), 'sample' => $order($new)->limit(self::SAMPLE)->get()],
            'fixed' => ['count' => (clone $fixed)->count(), 'sample' => $order($fixed)->limit(self::SAMPLE)->get()],
            'regressed' => ['count' => (clone $regressed)->count(), 'sample' => $order($regressed)->limit(self::SAMPLE)->get()],
            'scoreChange' => ($before !== null && $now !== null) ? $now - $before : null,
        ];
    }
}
