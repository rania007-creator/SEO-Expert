<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\IssueGroup;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Crawl;
use App\Models\CrawlScore;
use Illuminate\Support\Facades\DB;

/**
 * SEO health score (guide section 6.4).
 *
 *  group score = clamp(100 x (1 - sum(weight x share)), 0, 100)
 *  share       = affected pages / crawled pages (a site-wide rule has share 1 when it fires)
 *  overall     = weighted average of the groups that have rules, weights from config('seo.score.group_weights')
 *
 * Groups are read from the rule registry, so Module 4 adds the on-page and content scores by registering rules only.
 * Ignored issues and info-level notes do not lower the score. A crawl without pages has no score at all.
 */
class ScoreCalculator
{
    public function __construct(private RuleRegistry $registry) {}

    /**
     * @param  array<string, int>  $affected  rule code => number of affected pages
     * @return array{overall: int|null, groups: array<string, int|null>}
     */
    public function calculate(int $crawledPages, array $affected): array
    {
        $groups = [];
        foreach (IssueGroup::cases() as $group) {
            $groups[$group->value] = null;
        }
        if ($crawledPages <= 0) {
            return ['overall' => null, 'groups' => $groups];
        }

        foreach ($this->registry->groups() as $group) {
            $loss = 0.0;
            foreach ($this->registry->forGroup($group) as $rule) {
                $count = $affected[$rule->code()] ?? 0;
                if ($count <= 0) {
                    continue;
                }
                $share = $rule->scope() === 'site' ? 1.0 : min(1.0, $count / $crawledPages);
                $loss += $rule->weight() * $share;
            }
            $groups[$group->value] = (int) round(max(0.0, min(100.0, 100 * (1 - $loss))));
        }

        $weights = (array) config('seo.score.group_weights');
        $sum = 0.0;
        $total = 0.0;
        foreach ($groups as $name => $score) {
            if ($score === null) {
                continue;
            }
            $weight = (float) ($weights[$name] ?? 0);
            $sum += $weight * $score;
            $total += $weight;
        }

        return ['overall' => $total > 0 ? (int) round($sum / $total) : null, 'groups' => $groups];
    }

    /** Counts the issues of a crawl that lower the score and stores the result in crawl_scores. */
    public function store(Crawl $crawl, int $crawledPages): CrawlScore
    {
        $affected = DB::table('issues')->where('crawl_id', $crawl->id)
            ->where('status', IssueStatus::Open->value)->where('severity', '!=', IssueSeverity::Info->value)
            ->selectRaw('rule_code, COUNT(DISTINCT IFNULL(page_id, -id)) AS affected')->groupBy('rule_code')
            ->pluck('affected', 'rule_code')->map(fn ($n) => (int) $n)->all();

        $result = $this->calculate($crawledPages, $affected);

        $severity = array_fill_keys(IssueSeverity::values(), 0);
        foreach (DB::table('issues')->where('crawl_id', $crawl->id)->where('status', IssueStatus::Open->value)->selectRaw('severity, COUNT(*) AS total')->groupBy('severity')->pluck('total', 'severity') as $name => $total) {
            $severity[$name] = (int) $total;
        }
        $regressions = DB::table('issues')->where('crawl_id', $crawl->id)->where('is_regression', true)->where('status', IssueStatus::Open->value)->count();

        return CrawlScore::updateOrCreate(['crawl_id' => $crawl->id], [
            'project_id' => $crawl->project_id,
            'overall' => $result['overall'],
            'technical' => $result['groups']['technical'],
            'on_page' => $result['groups']['on_page'],
            'content' => $result['groups']['content'],
            'performance' => $result['groups']['performance'],
            'authority' => $result['groups']['authority'],
            'counts' => [
                'severity' => $severity,
                'open' => array_sum($severity),
                'ignored' => DB::table('issues')->where('crawl_id', $crawl->id)->where('status', IssueStatus::Ignored->value)->count(),
                'pages' => $crawledPages,
                'regressions' => $regressions,
                'affected' => $affected,
            ],
        ]);
    }
}
