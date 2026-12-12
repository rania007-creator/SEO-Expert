<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Contracts\HttpFetcher;
use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Crawl;
use App\Models\CrawlScore;
use App\Notifications\CrawlAnalyzed;
use App\Services\Audit\PageSpeed\PageSpeedCollector;
use App\Services\OnPage\OnPageRunner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Analyses one finished crawl: rules -> issues (with lifecycle carried over from the previous analysed crawl) -> scores.
 * Safe to run twice: the issues of the crawl are replaced in one transaction and ignored issues stay ignored.
 */
class AuditRunner
{
    public function __construct(
        private RuleRegistry $registry,
        private ScoreCalculator $scores,
        private AuditLogger $audit,
        private HttpFetcher $fetcher,
        private PageSpeedCollector $pageSpeed,
        private OnPageRunner $onPage,
    ) {}

    public function previousAnalysed(Crawl $crawl): ?Crawl
    {
        return Crawl::query()
            ->where('project_id', $crawl->project_id)->where('id', '<', $crawl->id)
            ->where('status', CrawlStatus::Completed->value)->where('analysis_status', AnalysisStatus::Completed->value)
            ->orderByDesc('id')->first();
    }

    public function run(Crawl $crawl): CrawlScore
    {
        $crawl->refresh();
        $firstRun = $crawl->analyzed_at === null;
        Crawl::whereKey($crawl->id)->update(['analysis_status' => AnalysisStatus::Running->value, 'analysis_error' => null]);

        $project = $crawl->project;
        $this->onPage->applyKeywords($crawl);   // Module 4: the keywords chosen in the UI count for the keyword rules
        $ctx = new CrawlContext($crawl, $project, CrawlContext::thresholdsFor($project), $this->fetcher);
        $engine = new RuleEngine($this->registry);
        $previous = $this->previousAnalysed($crawl);
        $now = now();
        $stats = ['new' => 0, 'regressed' => 0, 'fixed' => 0];

        DB::transaction(function () use ($crawl, $ctx, $engine, $previous, $now, &$stats) {
            // What the users already decided about this crawl survives a re-analysis.
            $own = DB::table('issues')->where('crawl_id', $crawl->id)
                ->get(['fingerprint', 'status', 'ignore_reason', 'ignored_by', 'ignored_at', 'first_seen_at'])->keyBy('fingerprint');
            DB::table('issues')->where('crawl_id', $crawl->id)->delete();

            $batch = [];
            foreach ($engine->run($ctx) as $found) {
                $batch[] = $found;
                if (count($batch) >= (int) config('seo.audit.batch_size')) {
                    $this->flush($crawl, $previous, $own, $batch, $now, $stats);
                    $batch = [];
                }
            }
            $this->flush($crawl, $previous, $own, $batch, $now, $stats);

            if ($previous !== null) {
                $stats['fixed'] = $this->markDisappearedFixed($previous, $crawl, $now);
            }
        });

        // Module 4: page scores and the content-depth summary (a failure here must not lose the rule results).
        try {
            $this->onPage->scorePages($crawl);
        } catch (Throwable $e) {
            report($e);
        }

        $pagesCrawled = $ctx->crawledCount();
        $score = $this->scores->store($crawl, $pagesCrawled);
        $score->forceFill(['counts' => ($score->counts ?? []) + ['new' => $stats['new'], 'fixed' => $stats['fixed'], 'regressed' => $stats['regressed']]])->save();

        try {
            $this->pageSpeed->collect($crawl);
        } catch (Throwable $e) {
            report($e);
        }

        Crawl::whereKey($crawl->id)->update([
            'analysis_status' => AnalysisStatus::Completed->value, 'analysis_error' => null, 'analyzed_at' => now(),
            'rule_errors' => $engine->errors === [] ? null : json_encode($engine->errors),
        ]);
        $crawl->refresh();

        $this->audit->logSafely('audit.completed', $project, [], [
            'overall' => $score->overall, 'open' => $score->counts['open'] ?? 0, 'new' => $stats['new'], 'fixed' => $stats['fixed'], 'regressed' => $stats['regressed'],
        ], ['crawl_id' => $crawl->id], subject: $crawl);

        if ($firstRun) {
            $this->notify($crawl, $score);
        }

        return $score;
    }

    /**
     * @param  Collection<int|string, \stdClass>  $own  this crawl's rows from a previous analysis, by fingerprint
     * @param  list<array{rule: Rule, severity: IssueSeverity, data: IssueData, fingerprint: string}>  $batch
     * @param  array{new: int, regressed: int, fixed: int}  $stats
     */
    private function flush(Crawl $crawl, ?Crawl $previous, $own, array $batch, $now, array &$stats): void
    {
        if ($batch === []) {
            return;
        }
        $fingerprints = array_column($batch, 'fingerprint');
        $before = $previous === null ? collect() : DB::table('issues')->where('crawl_id', $previous->id)->whereIn('fingerprint', $fingerprints)
            ->get(['fingerprint', 'status', 'ignore_reason', 'ignored_by', 'ignored_at', 'first_seen_at'])->keyBy('fingerprint');
        $wasFixed = DB::table('issues')->where('project_id', $crawl->project_id)->where('crawl_id', '<', $crawl->id)
            ->where('status', IssueStatus::Fixed->value)->whereIn('fingerprint', $fingerprints)->pluck('fingerprint')->flip();

        $rows = [];
        foreach ($batch as $found) {
            $fp = $found['fingerprint'];
            $mine = $own[$fp] ?? null;
            $prev = $before[$fp] ?? null;
            $ignoredSource = ($mine && $mine->status === IssueStatus::Ignored->value) ? $mine : (($prev && $prev->status === IssueStatus::Ignored->value) ? $prev : null);
            $regression = $ignoredSource === null && $prev === null && isset($wasFixed[$fp]);

            if ($prev === null && $mine === null && $ignoredSource === null) {
                $regression ? $stats['regressed']++ : $stats['new']++;
            } elseif ($prev === null && $mine === null) {
                $stats['new']++;
            } elseif ($prev === null) {
                // Re-analysis: classify like the first analysis did.
                $regression ? $stats['regressed']++ : $stats['new']++;
            }

            $rows[] = [
                'crawl_id' => $crawl->id, 'project_id' => $crawl->project_id, 'page_id' => $found['data']->pageId,
                'rule_code' => $found['rule']->code(), 'group' => $found['rule']->group()->value, 'severity' => $found['severity']->value,
                'evidence' => json_encode($found['data']->evidence, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'status' => $ignoredSource ? IssueStatus::Ignored->value : IssueStatus::Open->value,
                'is_regression' => $regression,
                'ignore_reason' => $ignoredSource?->ignore_reason, 'ignored_by' => $ignoredSource?->ignored_by, 'ignored_at' => $ignoredSource?->ignored_at,
                'first_seen_at' => $mine->first_seen_at ?? $prev->first_seen_at ?? $now,
                'last_seen_at' => $now, 'fixed_at' => null, 'fingerprint' => $fp, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('issues')->insert($chunk);
        }
    }

    /**
     * Issues of the previous crawl that are gone now become "fixed". Only when the page itself was seen again in this
     * crawl: a smaller crawl limit must not turn unseen pages into false "fixed" issues. Ignored issues stay ignored.
     */
    private function markDisappearedFixed(Crawl $previous, Crawl $crawl, $now): int
    {
        return DB::update(
            'UPDATE issues i SET i.status = ?, i.fixed_at = ?, i.updated_at = ?
             WHERE i.crawl_id = ? AND i.status = ?
               AND NOT EXISTS (SELECT 1 FROM (SELECT fingerprint FROM issues WHERE crawl_id = ?) c WHERE c.fingerprint = i.fingerprint)
               AND (i.page_id IS NULL OR EXISTS (SELECT 1 FROM pages pp JOIN pages cp ON cp.url_hash = pp.url_hash AND cp.crawl_id = ? WHERE pp.id = i.page_id))',
            [IssueStatus::Fixed->value, $now, $now, $previous->id, IssueStatus::Open->value, $crawl->id, $crawl->id],
        );
    }

    private function notify(Crawl $crawl, CrawlScore $score): void
    {
        $critical = (int) DB::table('issues')->where('crawl_id', $crawl->id)->where('status', IssueStatus::Open->value)->where('severity', IssueSeverity::Critical->value)->count();
        $recipients = $crawl->project->members()->wherePivotIn('role', ['owner', 'seo_manager'])->get();
        if ($recipients->isEmpty()) {
            return;
        }
        Notification::send($recipients, new CrawlAnalyzed($crawl, $score->overall, $critical));
    }
}
