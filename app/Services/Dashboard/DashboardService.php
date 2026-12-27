<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\ActionStatus;
use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Enums\IntegrationProvider;
use App\Enums\IntegrationStatus;
use App\Enums\IssueGroup;
use App\Enums\ReportStatus;
use App\Models\Action;
use App\Models\Alert;
use App\Models\Crawl;
use App\Models\CrawlScore;
use App\Models\DashboardSummary;
use App\Models\Integration;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\Report;
use App\Models\SyncRun;
use App\Services\Audit\RuleRegistry;
use App\Services\Google\AnalyticsExplorer;
use App\Services\Google\SearchExplorer;
use App\Services\Keywords\KeywordExplorer;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The numbers of the SEO dashboard (guide M12.2), and the one place the reports read them from (M12.4: "data comes from the same services as
 * the dashboard"). It answers five questions: (1) SEO health, (2) organic performance, (3) priority issues, (4) keyword overview,
 * (5) recent activity, plus the "at a glance" tiles and next steps for a new project.
 *
 * Nothing here is invented: every figure is read from the tables of Modules 2–11 through their own services where one exists
 * (SearchExplorer, AnalyticsExplorer, KeywordExplorer, the audit's crawl scores and issues). The full result is stored in
 * `dashboard_summaries` (key "dashboard") by refresh(); the controller reads that row and computes directly only when it is missing or stale.
 */
class DashboardService
{
    public const KEY = 'dashboard';

    public const RANGES = [7, 28, 90];

    /** Issue severity => dashboard bucket (critical / important / opportunity). */
    public const BUCKETS = ['critical' => 'critical', 'high' => 'important', 'medium' => 'important', 'low' => 'opportunity', 'info' => 'opportunity'];

    public function __construct(
        private SearchExplorer $search,
        private AnalyticsExplorer $analytics,
        private RuleRegistry $rules,
    ) {}

    /**
     * The stored summary, computed now (and stored) when it is missing, older than `seo.dashboard.stale_minutes`, or older than the latest audit
     * analysis (Module 4 finishes an analysis with a query update, which no model event reports). @return array<string, mixed>
     */
    public function summary(Project $project): array
    {
        $row = DashboardSummary::query()->where('project_id', $project->id)->where('key', self::KEY)->first();
        $stale = (int) config('seo.dashboard.stale_minutes', 360);
        if ($row !== null && $row->computed_at->gt(Clock::now()->subMinutes($stale))
            && ! $project->crawls()->where('analysis_status', AnalysisStatus::Completed->value)->where('analyzed_at', '>', $row->computed_at)->exists()) {
            return $row->value;
        }

        return $this->refresh($project);
    }

    /** Recomputes and stores the summary; the cached chart series of the project change with it (the cache key carries the version). @return array<string, mixed> */
    public function refresh(Project $project): array
    {
        $value = $this->compute($project);
        DashboardSummary::query()->updateOrCreate(['project_id' => $project->id, 'key' => self::KEY], ['value' => $value, 'computed_at' => Clock::now()]);
        Cache::forget($this->versionKey($project));

        return $value;
    }

    /** @return array<string, mixed> */
    public function compute(Project $project): array
    {
        $crawl = $this->analysedCrawl($project);
        $through = $this->dataThrough($project);
        $hasSearch = $this->search->hasData($project);
        $hasAnalytics = $this->analytics->hasData($project);

        $performance = [];
        if ($through !== null) {
            foreach (self::RANGES as $days) {
                $performance[(string) $days] = $this->performance($project, $through->subDays($days - 1)->toDateString(), $through->toDateString(), false);
            }
        }

        $health = $this->health($project, $crawl);
        $issues = $this->issues($project, $crawl);
        $keywords = $this->keywords($project);

        return [
            'state' => ($crawl === null && $through === null) ? 'empty' : 'data',
            'project' => ['domain' => $project->domain],
            'meta' => [
                'generated_at' => Clock::now()->toIso8601String(),
                'data_through' => $through?->toDateString(),
                'latest_crawl' => $crawl?->finished_at?->toDateString() ?? $crawl?->created_at?->toDateString(),
                'sources' => ['crawler' => $crawl !== null, 'search_console' => $hasSearch, 'analytics' => $hasAnalytics],
            ],
            'health' => $health,
            'daily' => $through === null ? [] : $this->daily($project, $through->subDays((int) config('seo.dashboard.series_days', 180) - 1), $through),
            'performance' => $performance,
            'issues' => $issues,
            'keywords' => $keywords,
            'activity' => $this->activity($project),
            'summary' => $this->tiles($project, $crawl),
            'next_steps' => $this->nextSteps($project, $crawl),
        ];
    }

    /** The newest day with search or analytics data (the presets end there, like the Google Data page). */
    public function dataThrough(Project $project): ?CarbonImmutable
    {
        $dates = array_filter([
            $this->search->bounds($project)['latest'] ?? null,
            DB::table('analytics_metrics')->where('project_id', $project->id)->where('kind', 'total')->max('date'),
        ]);

        return $dates === [] ? null : CarbonImmutable::parse((string) max($dates))->startOfDay();
    }

    /**
     * Organic performance of a range and the same number of days just before it: clicks, impressions, CTR (%), average position (weighted
     * by impressions), organic users and sessions, with the change in percent (null when the previous value is 0 or missing).
     *
     * @return array{from: string, to: string, previous_from: string, previous_to: string, current: array<string, float|int>, previous: array<string, float|int>, deltas: array<string, float|null>, daily?: list<array<string, mixed>>}
     */
    public function performance(Project $project, string $from, string $to, bool $withDaily = true): array
    {
        $prev = SearchExplorer::previousRange($from, $to);
        $current = $this->totals($project, $from, $to);
        $previous = $this->totals($project, $prev['from'], $prev['to']);
        $deltas = [];
        foreach ($current as $k => $v) {
            $deltas[$k] = self::change((float) $v, (float) $previous[$k]);
        }
        $out = ['from' => $from, 'to' => $to, 'previous_from' => $prev['from'], 'previous_to' => $prev['to'], 'current' => $current, 'previous' => $previous, 'deltas' => $deltas];
        if ($withDaily) {
            $out['daily'] = $this->daily($project, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
        }

        return $out;
    }

    /** Percentage change, safe for zero and missing values. */
    public static function change(float $now, float $before): ?float
    {
        if ($before == 0.0 || ! is_finite($now) || ! is_finite($before)) {
            return null;
        }

        return round(($now - $before) / abs($before) * 100, 1);
    }

    /** Daily trend chart data, cached for a short time per project (M12.3). @return array<string, mixed> */
    public function trend(Project $project, string $from, string $to): array
    {
        $version = Cache::rememberForever($this->versionKey($project), fn () => (string) microtime(true));
        $key = 'dashboard:'.$project->id.':'.$version.':trend:'.$from.':'.$to;

        return Cache::remember($key, (int) config('seo.dashboard.chart_cache_seconds', 300), fn () => $this->performance($project, $from, $to));
    }

    /** One row per day of the range; a day without data has null values (a gap in the chart), never an invented 0 position. @return list<array<string, mixed>> */
    public function daily(Project $project, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $search = collect($this->search->summary($project, $from->toDateString(), $to->toDateString())['daily'])->keyBy('date');
        $ga = collect($this->analytics->summary($project, $from->toDateString(), $to->toDateString())['daily'])->keyBy('date');
        $rows = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $k = $d->toDateString();
            $s = $search->get($k);
            $a = $ga->get($k);
            $rows[] = [
                'date' => $k,
                'clicks' => $s['clicks'] ?? null, 'impressions' => $s['impressions'] ?? null,
                'ctr' => $s !== null && $s['impressions'] > 0 ? round($s['clicks'] / $s['impressions'] * 100, 2) : null,
                'position' => $s !== null && $s['impressions'] > 0 ? round((float) $s['position'], 1) : null,
                'users' => $a['users'] ?? null, 'sessions' => $a['sessions'] ?? null,
            ];
        }

        return $rows;
    }

    /** The latest crawl whose audit finished (the one the Audit page shows by default). */
    public function analysedCrawl(Project $project): ?Crawl
    {
        return $project->crawls()->where('status', CrawlStatus::Completed->value)->where('analysis_status', AnalysisStatus::Completed->value)->latest('id')->first();
    }

    /** @return array<string, mixed> */
    public function health(Project $project, ?Crawl $crawl): array
    {
        $score = $crawl === null ? null : CrawlScore::query()->where('crawl_id', $crawl->id)->first();
        $prev = $crawl === null ? null : CrawlScore::query()->where('project_id', $project->id)->where('crawl_id', '<', $crawl->id)->whereNotNull('overall')->latest('crawl_id')->first();
        $hints = [
            'technical' => __('Crawlability, status codes, redirects, canonicals'),
            'on_page' => __('Titles, meta descriptions, headings, images'),
            'content' => __('Thin pages, duplicates, readability'),
            'performance' => __('Page weight and response time from the crawl'),
            'authority' => __('Needs a backlink data provider, which is not connected yet'),
        ];
        $groups = [];
        foreach (IssueGroup::cases() as $g) {
            $value = $score?->{$g->value};
            $groups[] = [
                'key' => $g->value, 'label' => $g->label(), 'score' => $value === null ? null : (int) $value, 'previous' => $prev?->{$g->value} === null ? null : (int) $prev->{$g->value},
                'available' => $value !== null,
                'hint' => $value === null && $g !== IssueGroup::Authority ? __('Not available yet: no data for this group in the latest audit.') : $hints[$g->value],
            ];
        }
        $history = CrawlScore::query()->where('project_id', $project->id)->whereNotNull('overall')->latest('crawl_id')->limit(8)->get(['crawl_id', 'overall', 'created_at'])
            ->reverse()->values()->map(fn (CrawlScore $s) => ['label' => $s->created_at?->format('M j') ?? '#'.$s->crawl_id, 'score' => (int) $s->overall])->all();
        $overall = $score?->overall === null ? null : (int) $score->overall;

        return [
            'available' => $overall !== null,
            'score' => $overall, 'previous' => $prev?->overall === null ? null : (int) $prev->overall,
            'grade' => self::grade($overall), 'groups' => $groups, 'history' => $history,
        ];
    }

    public static function grade(?int $score): string
    {
        return match (true) {
            $score === null => __('Not available yet'),
            $score >= 90 => __('Excellent'),
            $score >= 75 => __('Good'),
            $score >= 50 => __('Needs work'),
            default => __('Poor'),
        };
    }

    /** Open issues of the latest analysed crawl in three buckets, and the most important issue types. @return array<string, mixed> */
    public function issues(Project $project, ?Crawl $crawl): array
    {
        $out = ['critical' => 0, 'important' => 0, 'opportunity' => 0, 'top' => [], 'crawl_id' => $crawl?->id];
        if ($crawl === null) {
            return $out;
        }
        $base = fn () => DB::table('issues')->where('project_id', $project->id)->where('crawl_id', $crawl->id)->where('status', 'open');
        foreach ($base()->selectRaw('severity, COUNT(*) AS n')->groupBy('severity')->pluck('n', 'severity') as $severity => $n) {
            $bucket = self::BUCKETS[(string) $severity] ?? 'opportunity';
            $out[$bucket] += (int) $n;
        }
        $out['top'] = $base()->selectRaw("rule_code, MIN(FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')) AS rank_, COUNT(*) AS n")
            ->groupBy('rule_code')->orderBy('rank_')->orderByDesc('n')->orderBy('rule_code')->limit(6)->get()
            ->map(function ($r) use ($project) {
                $severity = ['critical', 'high', 'medium', 'low', 'info'][max(0, (int) $r->rank_ - 1)] ?? 'info';
                $rule = $this->rules->has((string) $r->rule_code) ? $this->rules->get((string) $r->rule_code) : null;

                return [
                    'code' => (string) $r->rule_code, 'label' => $rule?->title() ?? (string) $r->rule_code, 'count' => (int) $r->n,
                    'severity' => self::BUCKETS[$severity], 'group' => $rule?->group()->label() ?? '',
                    'url' => route('audit.rule', ['project' => $project->id, 'rule' => (string) $r->rule_code]),
                ];
            })->all();

        return $out;
    }

    /** Keyword overview (Module 6's own numbers) and the top quick wins. @return array<string, mixed> */
    public function keywords(Project $project): array
    {
        $kpis = app(KeywordExplorer::class)->overview($project, 28)['kpis'];
        $wins = Opportunity::query()->where('project_id', $project->id)->where('type', 'quick_win')->where('status', 'open')
            ->orderByDesc('gain')->orderByDesc('score')->orderBy('id')->limit(5)->get()
            ->map(function (Opportunity $o) {
                $m = (array) $o->metrics;

                return [
                    'keyword' => (string) $o->query, 'position' => round((float) ($m['position'] ?? 0), 1), 'impressions' => (int) ($m['impressions'] ?? 0),
                    'ctr' => round((float) ($m['ctr'] ?? 0) * 100, 1), 'page' => self::path((string) $o->url), 'gain' => (int) $o->gain,
                ];
            })->all();

        return $kpis + ['quick_wins' => $wins];
    }

    /** The newest events of the project: applied changes, crawls, alerts, reports and Google syncs. @return list<array{type: string, text: string, at: string}> */
    public function activity(Project $project, int $limit = 8): array
    {
        $items = collect();
        Action::query()->where('project_id', $project->id)->where('status', ActionStatus::Completed->value)->whereNotNull('completed_at')
            ->latest('completed_at')->limit($limit)->get(['id', 'title', 'completed_at', 'verification_status', 'rolled_back_at'])
            ->each(function (Action $a) use ($items) {
                $how = $a->rolled_back_at !== null ? __('rolled back') : match ($a->verification_status) {
                    'verified' => __('verified on the live page'), 'failed' => __('not visible on the live page'), 'reverted' => __('reverted on the live page'), default => __('applied'),
                };
                $items->push(['type' => 'action', 'text' => __('":t" :how', ['t' => $a->title, 'how' => $how]), 'at' => $a->completed_at->toIso8601String()]);
            });
        $project->crawls()->where('status', CrawlStatus::Completed->value)->latest('id')->limit(3)->get(['id', 'pages_crawled', 'finished_at', 'created_at'])
            ->each(fn (Crawl $c) => $items->push(['type' => 'crawl', 'text' => __('Crawl finished: :n pages', ['n' => number_format((int) $c->pages_crawled)]), 'at' => ($c->finished_at ?? $c->created_at)->toIso8601String()]));
        Alert::query()->where('project_id', $project->id)->latest('last_triggered_at')->limit($limit)->get(['id', 'title', 'last_triggered_at'])
            ->each(fn (Alert $a) => $items->push(['type' => 'alert', 'text' => $a->title, 'at' => $a->last_triggered_at->toIso8601String()]));
        Report::query()->where('project_id', $project->id)->where('status', ReportStatus::Ready->value)->latest('finished_at')->limit(3)->get(['id', 'title', 'finished_at', 'created_at'])
            ->each(fn (Report $r) => $items->push(['type' => 'report', 'text' => __('Report ":t" generated', ['t' => $r->title]), 'at' => ($r->finished_at ?? $r->created_at)->toIso8601String()]));
        SyncRun::query()->where('project_id', $project->id)->whereIn('status', [SyncRun::SUCCESS, SyncRun::PARTIAL])->whereNotNull('finished_at')->latest('finished_at')->limit(3)
            ->get(['id', 'to_date', 'finished_at'])
            ->each(fn (SyncRun $s) => $items->push(['type' => 'sync', 'text' => $s->to_date ? __('Google data synced up to :d', ['d' => $s->to_date->toDateString()]) : __('Google data synced'), 'at' => $s->finished_at->toIso8601String()]));

        return $items->sortByDesc('at')->take($limit)->values()->all();
    }

    /** The "example experience" summary tiles. @return list<array{key: string, label: string, value: int, hint: string}> */
    public function tiles(Project $project, ?Crawl $crawl): array
    {
        $open = fn (string $table, string $status = 'open') => (int) DB::table($table)->where('project_id', $project->id)->where('status', $status)->count();
        $important = $crawl === null ? 0 : (int) DB::table('issues')->where('project_id', $project->id)->where('crawl_id', $crawl->id)->where('status', 'open')
            ->whereIn('severity', ['critical', 'high', 'medium'])->count();

        return [
            ['key' => 'pages', 'label' => __('Pages crawled'), 'value' => $crawl === null ? 0 : (int) $crawl->pages_crawled, 'hint' => __('In the latest audited crawl')],
            ['key' => 'issues', 'label' => __('Technical issues'), 'value' => $important, 'hint' => __('Critical and important, still open')],
            ['key' => 'ctr', 'label' => __('CTR opportunities'), 'value' => (int) DB::table('opportunities')->where('project_id', $project->id)->where('type', 'low_ctr')->where('status', 'open')->count(), 'hint' => __('Pages ranking well with a low CTR')],
            ['key' => 'kw', 'label' => __('Keywords in positions 5–15'), 'value' => (int) DB::table('keywords')->where('project_id', $project->id)->whereBetween('current_position', [5, 15])->count(), 'hint' => __('Within reach of page one')],
            ['key' => 'gaps', 'label' => __('Content gaps'), 'value' => $open('content_gaps'), 'hint' => __('Topics competitors cover')],
            ['key' => 'links', 'label' => __('Internal-link opportunities'), 'value' => $open('internal_link_suggestions', 'suggested'), 'hint' => __('Pages that could link to each other')],
        ];
    }

    /** @return list<array{key: string, title: string, text: string, done: bool}> */
    public function nextSteps(Project $project, ?Crawl $crawl): array
    {
        $google = Integration::query()->where('project_id', $project->id)->where('provider', IntegrationProvider::GoogleSearchConsole->value)
            ->where('status', IntegrationStatus::Connected->value)->exists();
        $crawled = $crawl !== null || $project->crawls()->where('status', CrawlStatus::Completed->value)->exists();

        return [
            ['key' => 'verify', 'title' => __('Verify your website'), 'text' => __('Prove that you own the domain with a meta tag or a file.'), 'done' => $project->isVerified()],
            ['key' => 'crawl', 'title' => __('Run your first crawl'), 'text' => __('We read your pages and look for technical and on-page problems.'), 'done' => $crawled],
            ['key' => 'google', 'title' => __('Connect Google Search Console'), 'text' => __('Adds clicks, impressions, CTR and keyword positions.'), 'done' => $google],
        ];
    }

    public static function path(string $url): string
    {
        $p = parse_url($url, PHP_URL_PATH);

        return is_string($p) && $p !== '' ? $p : $url;
    }

    /** @return array<string, float|int> */
    private function totals(Project $project, string $from, string $to): array
    {
        $s = $this->search->summary($project, $from, $to)['totals'];
        $a = $this->analytics->summary($project, $from, $to)['totals'];

        return [
            'clicks' => (int) $s['clicks'], 'impressions' => (int) $s['impressions'], 'ctr' => round((float) $s['ctr'] * 100, 2), 'position' => round((float) $s['position'], 1),
            'users' => (int) $a['users'], 'sessions' => (int) $a['sessions'],
        ];
    }

    private function versionKey(Project $project): string
    {
        return 'dashboard:'.$project->id.':version';
    }
}
