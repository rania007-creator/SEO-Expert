<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Enums\CrawlStatus;
use App\Models\Project;
use App\Support\Countries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Server-side aggregation for the Search Console explorer (M5.8) and the page/crawl join (M5.9).
 * Everything is scoped to one project and one date range; the previous period (same length, directly before) is
 * computed here so the browser never has to aggregate rows.
 */
class SearchExplorer
{
    public const DIMENSIONS = ['queries', 'pages', 'countries', 'devices', 'appearance'];

    private const SORTS = ['clicks' => 'clicks', 'impressions' => 'impressions', 'ctr' => 'ctr', 'position' => 'position', 'label' => 'label'];

    /** @return array{from: string, to: string} */
    public static function previousRange(string $from, string $to): array
    {
        $a = CarbonImmutable::parse($from);
        $days = (int) $a->diffInDays(CarbonImmutable::parse($to)) + 1;

        return ['from' => $a->subDays($days)->toDateString(), 'to' => $a->subDay()->toDateString()];
    }

    /**
     * Totals and the daily series of a range.
     *
     * @return array{totals: array{clicks: int, impressions: int, ctr: float, position: float}, daily: list<array{date: string, clicks: int, impressions: int, position: float}>}
     */
    public function summary(Project $project, string $from, string $to): array
    {
        $rows = DB::table('search_metrics')
            ->where('project_id', $project->id)->where('search_appearance', '')->whereBetween('date', [$from, $to])
            ->selectRaw('date, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) AS weighted')
            ->groupBy('date')->orderBy('date')->get();

        $daily = [];
        $c = $i = 0;
        $w = 0.0;
        foreach ($rows as $r) {
            $daily[] = ['date' => (string) $r->date, 'clicks' => (int) $r->clicks, 'impressions' => (int) $r->impressions, 'position' => $r->impressions > 0 ? round((float) $r->weighted / (int) $r->impressions, 2) : 0.0];
            $c += (int) $r->clicks;
            $i += (int) $r->impressions;
            $w += (float) $r->weighted;
        }

        return ['totals' => ['clicks' => $c, 'impressions' => $i, 'ctr' => $i > 0 ? $c / $i : 0.0, 'position' => $i > 0 ? round($w / $i, 2) : 0.0], 'daily' => $daily];
    }

    /** The first and the newest day with imported search data, or null. */
    public function bounds(Project $project): ?array
    {
        $row = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')->selectRaw('MIN(date) AS a, MAX(date) AS b')->first();

        return $row && $row->a ? ['first' => (string) $row->a, 'latest' => (string) $row->b] : null;
    }

    public function hasData(Project $project): bool
    {
        return DB::table('search_metrics')->where('project_id', $project->id)->exists();
    }

    /**
     * One page of a dimension table, sorted and filtered on the server.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, per: int}
     */
    public function rows(Project $project, string $dim, string $from, string $to, string $q = '', string $sort = 'clicks', string $dir = 'desc', int $page = 1, int $per = 10, bool $compare = true, int $maxPer = 100): array
    {
        [$keyExpr, $labelExpr, $appearance] = $this->dimension($dim);
        $per = max(1, min($per, $maxPer));
        $sortKey = self::SORTS[$sort] ?? 'clicks';
        $dir = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';

        $base = fn (string $a, string $b) => DB::table('search_metrics')->where('project_id', $project->id)
            ->when($appearance, fn ($qq) => $qq->where('search_appearance', '!=', ''), fn ($qq) => $qq->where('search_appearance', ''))
            ->whereBetween('date', [$a, $b]);

        $filtered = $base($from, $to);
        $q = trim($q);
        if ($q !== '' && in_array($dim, ['queries', 'pages', 'appearance'], true)) {
            $filtered->where($dim === 'queries' ? 'query' : ($dim === 'pages' ? 'page_url' : 'search_appearance'), 'like', '%'.addcslashes($q, '%_\\').'%');
        } elseif ($q !== '' && $dim === 'devices') {
            $filtered->where('device', 'like', '%'.addcslashes($q, '%_\\').'%');
        } elseif ($q !== '' && $dim === 'countries') {
            $codes = array_keys(array_filter(self::countryNames(), fn ($n) => stripos($n, $q) !== false));
            $filtered->where(fn ($w) => $w->whereIn('country', $codes)->orWhere('country', 'like', '%'.addcslashes(strtoupper($q), '%_\\').'%'));
        }

        $total = (int) (clone $filtered)->selectRaw("COUNT(DISTINCT {$keyExpr}) AS n")->value('n');
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($page, $pages));

        $order = match ($sortKey) {
            'ctr' => 'SUM(clicks) / NULLIF(SUM(impressions), 0)',
            'position' => 'SUM(position * impressions) / NULLIF(SUM(impressions), 0)',
            'label' => 'label',
            default => 'SUM('.$sortKey.')',
        };
        $found = $filtered->selectRaw("{$keyExpr} AS k, MIN({$labelExpr}) AS label, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / NULLIF(SUM(impressions), 0) AS position")
            ->groupByRaw($keyExpr)->orderByRaw("{$order} {$dir}, k ASC")->offset(($page - 1) * $per)->limit($per)->get();

        $prev = [];
        if ($compare && $found->isNotEmpty()) {
            $range = self::previousRange($from, $to);
            $prev = $base($range['from'], $range['to'])->whereIn(DB::raw($keyExpr), $found->pluck('k')->all())
                ->selectRaw("{$keyExpr} AS k, SUM(clicks) AS clicks")->groupByRaw($keyExpr)->pluck('clicks', 'k')->all();
        }
        $crawl = $dim === 'pages' ? $this->crawlFacts($project, $found->pluck('k')->all()) : [];

        $rows = [];
        foreach ($found as $r) {
            $clicks = (int) $r->clicks;
            $impr = (int) $r->impressions;
            $pc = array_key_exists($r->k, $prev) ? (int) $prev[$r->k] : null;
            $row = [
                'label' => $dim === 'countries' ? Countries::name((string) $r->label) : (string) $r->label,
                'clicks' => $clicks, 'impressions' => $impr, 'ctr' => $impr > 0 ? $clicks / $impr : 0.0,
                'position' => round((float) $r->position, 1),
                'prev_clicks' => $pc,
                'delta' => $compare && $pc !== null && $pc > 0 ? round(($clicks - $pc) / $pc * 100, 1) : null,
            ];
            if ($dim === 'pages') {
                $row += $crawl[$r->k] ?? ['crawled' => false, 'detail_url' => null, 'problem' => null];
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per];
    }

    /**
     * Top queries of one page URL (page detail, M5.9).
     *
     * @return array{clicks: int, impressions: int, ctr: float, position: float, queries: list<array{label: string, clicks: int, impressions: int, position: float}>}|null
     */
    public function pageMetrics(Project $project, string $pageUrl, string $from, string $to): ?array
    {
        $hash = MetricNormalizer::hash(MetricNormalizer::pageUrl($pageUrl));
        $base = fn () => DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')->where('page_hash', $hash)->whereBetween('date', [$from, $to]);
        $t = $base()->selectRaw('SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) AS weighted')->first();
        if (! $t || (int) $t->impressions === 0) {
            return null;
        }
        $queries = $base()->selectRaw('MIN(query) AS label, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / NULLIF(SUM(impressions), 0) AS position')
            ->groupBy('query_hash')->orderByRaw('SUM(clicks) DESC, SUM(impressions) DESC')->limit(5)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'clicks' => (int) $r->clicks, 'impressions' => (int) $r->impressions, 'position' => round((float) $r->position, 1)])->all();

        return ['clicks' => (int) $t->clicks, 'impressions' => (int) $t->impressions, 'ctr' => (int) $t->clicks / (int) $t->impressions,
            'position' => round((float) $t->weighted / (int) $t->impressions, 1), 'queries' => $queries];
    }

    /**
     * Pages with search impressions in the range whose latest crawl found a problem (M5.9).
     *
     * @return list<array{url: string, impressions: int, problem: string, tone: string}>
     */
    public function crawlProblems(Project $project, string $from, string $to, int $limit = 15): array
    {
        $crawlId = $this->latestCrawlId($project);
        if ($crawlId === null) {
            return [];
        }
        $rows = DB::table('search_metrics AS s')
            ->join('pages AS p', fn ($j) => $j->on('p.url_hash', '=', 's.page_hash')->where('p.crawl_id', $crawlId))
            ->where('s.project_id', $project->id)->where('s.search_appearance', '')->whereBetween('s.date', [$from, $to])
            ->where(fn ($w) => $w->where('p.status_code', '>=', 400)->orWhereNull('p.status_code')->orWhere('p.is_indexable', false)->orWhere('p.is_orphan', true)->orWhere('p.blocked_by_robots', true))
            ->groupBy('p.id', 'p.url', 'p.status_code', 'p.is_indexable', 'p.is_orphan', 'p.blocked_by_robots', 'p.fetch_error')
            ->selectRaw('p.url, p.status_code, p.is_indexable, p.is_orphan, p.blocked_by_robots, p.fetch_error, SUM(s.impressions) AS impressions')
            ->orderByRaw('SUM(s.impressions) DESC')->limit($limit)->get();

        return $rows->map(function ($r) {
            [$problem, $tone] = self::describeProblem($r);

            return ['url' => (string) $r->url, 'impressions' => (int) $r->impressions, 'problem' => $problem, 'tone' => $tone];
        })->all();
    }

    private static function describeProblem(object $p): array
    {
        if ($p->status_code === null) {
            return [__('Could not be fetched in the crawl'), 'danger'];
        }
        if ($p->status_code >= 500) {
            return [__('Server error (:code)', ['code' => $p->status_code]), 'danger'];
        }
        if ($p->status_code >= 400) {
            return [__('Broken page (:code)', ['code' => $p->status_code]), 'danger'];
        }
        if ($p->blocked_by_robots) {
            return [__('Blocked by robots.txt'), 'danger'];
        }
        if (! $p->is_indexable) {
            return [__('Not indexable (noindex or canonical elsewhere)'), 'danger'];
        }

        return [__('Orphan page (no internal links)'), 'warning'];
    }

    /**
     * For page URL hashes: is the URL in the latest crawl, where is its detail page, which problem was found.
     *
     * @param  list<string>  $hashes
     * @return array<string, array{crawled: bool, detail_url: ?string, problem: ?string}>
     */
    private function crawlFacts(Project $project, array $hashes): array
    {
        $crawlId = $this->latestCrawlId($project);
        if ($crawlId === null || $hashes === []) {
            return [];
        }
        $out = [];
        foreach (DB::table('pages')->where('crawl_id', $crawlId)->whereIn('url_hash', $hashes)->get(['id', 'url_hash', 'status_code', 'is_indexable', 'is_orphan', 'blocked_by_robots']) as $p) {
            $problem = ($p->status_code === null || $p->status_code >= 400 || $p->blocked_by_robots || ! $p->is_indexable || $p->is_orphan) ? self::describeProblem($p)[0] : null;
            $out[$p->url_hash] = ['crawled' => true, 'detail_url' => route('crawls.pages.show', [$project, $crawlId, $p->id]), 'problem' => $problem];
        }

        return $out;
    }

    private function latestCrawlId(Project $project): ?int
    {
        $id = DB::table('crawls')->where('project_id', $project->id)->where('status', CrawlStatus::Completed->value)->orderByDesc('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** @return array{0: string, 1: string, 2: bool} key expression, label expression, appearance table? */
    private function dimension(string $dim): array
    {
        return match ($dim) {
            'queries' => ['query_hash', 'query', false],
            'pages' => ['page_hash', 'page_url', false],
            'countries' => ['country', 'country', false],
            'devices' => ['device', 'device', false],
            'appearance' => ['search_appearance', 'search_appearance', true],
            default => throw new InvalidArgumentException('Unknown report.'),
        };
    }

    /** @return array<string, string> */
    private static function countryNames(): array
    {
        static $names = null;

        return $names ??= collect(['USA', 'GBR', 'CAN', 'AUS', 'DEU', 'FRA', 'IND', 'PAK', 'BGD', 'LKA', 'NPL', 'CHN', 'JPN', 'KOR', 'SGP', 'MYS', 'IDN', 'PHL', 'THA', 'VNM', 'ARE', 'SAU', 'QAT', 'KWT', 'TUR', 'ISR', 'EGY', 'ZAF', 'NGA', 'KEN', 'GHA', 'MAR', 'ESP', 'ITA', 'PRT', 'NLD', 'BEL', 'CHE', 'AUT', 'IRL', 'SWE', 'NOR', 'DNK', 'FIN', 'POL', 'CZE', 'ROU', 'HUN', 'GRC', 'UKR', 'RUS', 'BRA', 'ARG', 'CHL', 'COL', 'PER', 'MEX', 'NZL', 'HKG', 'TWN', 'ZZZ'])
            ->mapWithKeys(fn ($c) => [$c => Countries::name($c)])->all();
    }
}
