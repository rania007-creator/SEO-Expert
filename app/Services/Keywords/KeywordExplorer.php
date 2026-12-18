<?php

declare(strict_types=1);

namespace App\Services\Keywords;

use App\Enums\Role;
use App\Enums\SearchIntent;
use App\Models\Integration;
use App\Models\Keyword;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\User;
use App\Services\Access\ProjectAccess;
use App\Services\Keywords\Providers\KeywordProviderManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read side of Module 6 (M6.8): the page data, the overview, the filtered/sorted/paginated keyword table, the keyword detail and the
 * opportunity list. Everything is computed on the server for one project; the browser never aggregates rows.
 */
class KeywordExplorer
{
    public const SORTS = ['query', 'intent', 'volume', 'difficulty', 'position', 'clicks', 'impressions', 'ctr', 'score', 'trend'];

    public const BUCKETS = ['top3', 'top10', 'top20', 'beyond', 'none'];

    private const MOVE = TopRankBuckets::MOVE;

    public function __construct(private KeywordSyncService $sync, private KeywordProviderManager $providers, private ProjectAccess $access) {}

    /** The `$kw` array the Keywords page reads (everything except the heavy data, which the JSON endpoints serve). @return array<string, mixed> */
    public function page(Project $project, User $user): array
    {
        $role = $this->access->role($user, $project);
        $windows = $this->sync->windows($project);
        $google = Integration::query()->where('project_id', $project->id)->where('provider', 'google_search_console')->first();
        $total = Keyword::query()->where('project_id', $project->id)->count();
        $provider = $this->providers->connection($project);
        $latest = $windows['current']['to'] ?? now('UTC')->subDays((int) config('seo.sync.lag_days'))->toDateString();

        return [
            'project' => ['domain' => $project->domain],
            'meta' => ['latest_date' => $latest, 'days' => (int) config('seo.keywords.history_days'), 'window' => (int) config('seo.keywords.window_days')],
            'config' => [
                'quick_win_min' => (int) config('seo.keywords.quick_win_min_position'), 'quick_win_max' => (int) config('seo.keywords.quick_win_max_position'),
                'min_impressions' => (int) config('seo.keywords.min_impressions'), 'decline_pct' => (int) config('seo.keywords.decline_pct'), 'rise_pct' => (int) config('seo.keywords.rising_pct'),
                'max_rows' => (int) config('seo.keywords.import_max_rows'), 'max_bytes' => (int) config('seo.keywords.import_max_kb') * 1024,
            ],
            'intents' => collect(SearchIntent::cases())->mapWithKeys(fn (SearchIntent $i) => [$i->value => $i->label()])->all(),
            'connected' => $google !== null && $google->property_identifier !== null,
            'total' => $total,
            'opportunity_total' => Opportunity::query()->where('project_id', $project->id)->where('status', 'open')->count(),
            'tags' => $this->tags($project),
            'can' => ['manage' => $role?->atLeast(Role::SeoManager) ?? false, 'provider' => $role?->atLeast(Role::Owner) ?? false],
            'provider' => [
                'connected' => $provider !== null && $provider->status->value === 'connected', 'name' => $provider?->provider->label(), 'key' => $provider?->provider->value,
                'error' => $provider?->last_error, 'checked' => Keyword::query()->where('project_id', $project->id)->whereNotNull('provider_checked_at')->max('provider_checked_at'),
            ],
            'urls' => [
                'overview' => route('keywords.overview.data', $project), 'list' => route('keywords.list', $project), 'opportunities' => route('keywords.opportunities', $project),
                'store' => route('keywords.store', $project), 'import' => route('keywords.import', $project), 'export' => route('keywords.export', $project), 'refresh' => route('keywords.refresh', $project),
                'keyword' => route('keywords.show', [$project, '__ID__']), 'provider' => route('keywords.provider', $project), 'provider_refresh' => route('keywords.provider.refresh', $project),
                'google' => route('google.index', $project), 'recommend' => route('recommendations.from-source', $project), 'recommendations' => route('recommendations.index', $project),
            ],
        ];
    }

    /** @return list<string> */
    public function tags(Project $project): array
    {
        $all = [];
        Keyword::query()->where('project_id', $project->id)->whereNotNull('tags')->where('tags', '!=', '[]')->limit(5000)->pluck('tags')->each(function ($tags) use (&$all) {
            foreach ((array) $tags as $t) {
                $all[(string) $t] = true;
            }
        });
        $names = array_keys($all);
        sort($names);

        return $names;
    }

    /** KPI cards, charts and movers for the Overview tab. @return array<string, mixed> */
    public function overview(Project $project, int $range): array
    {
        $range = in_array($range, [7, 28, 90], true) ? $range : 28;
        $base = fn () => DB::table('keywords')->where('project_id', $project->id)->whereNotNull('current_position');
        $kpi = $base()->selectRaw('COUNT(*) AS ranking, SUM(current_position <= 3) AS top3, SUM(current_position <= 10) AS top10, SUM(current_position <= 20) AS top20, '
            .'SUM(previous_position IS NOT NULL AND previous_position - current_position >= ?) AS improving, SUM(previous_position IS NOT NULL AND current_position - previous_position >= ?) AS declining, '
            .'SUM(current_position > 3 AND current_position <= 10) AS b2, SUM(current_position > 10 AND current_position <= 20) AS b3, SUM(current_position > 20) AS b4', [self::MOVE, self::MOVE])->first();

        $mover = fn (string $dir) => $base()->whereNotNull('previous_position')->whereRaw($dir === 'up' ? 'previous_position - current_position >= ?' : 'current_position - previous_position >= ?', [self::MOVE])
            ->orderByRaw(($dir === 'up' ? 'previous_position - current_position' : 'current_position - previous_position').' DESC, id')->limit(5)
            ->get(['id', 'keyword', 'previous_position', 'current_position'])
            ->map(fn ($k) => ['id' => (int) $k->id, 'query' => $k->keyword, 'prev_position' => round((float) $k->previous_position, 1), 'position' => round((float) $k->current_position, 1), 'delta' => round(abs($k->previous_position - $k->current_position), 1)])->all();

        $latest = $this->sync->windows($project)['current']['to'] ?? null;

        return [
            'kpis' => ['ranking' => (int) $kpi->ranking, 'top3' => (int) $kpi->top3, 'top10' => (int) $kpi->top10, 'top20' => (int) $kpi->top20, 'improving' => (int) $kpi->improving, 'declining' => (int) $kpi->declining],
            'dist' => [(int) $kpi->top3, (int) $kpi->b2, (int) $kpi->b3, (int) $kpi->b4],
            'trend' => $latest === null ? ['labels' => [], 'clicks' => [], 'position' => []] : $this->trend($project, $latest, $range),
            'movers' => ['up' => $mover('up'), 'down' => $mover('down')],
            'top_opportunities' => $this->opportunities($project, ['sort' => 'score'], 1, 5)['rows'],
        ];
    }

    /** Daily clicks and average position of the tracked keywords, from the stored ranking history. @return array{labels: list<string>, clicks: list<int|null>, position: list<float|null>} */
    private function trend(Project $project, string $latest, int $range): array
    {
        $end = CarbonImmutable::parse($latest);
        $from = $end->subDays($range - 1)->toDateString();
        $rows = DB::table('keyword_rankings')->where('project_id', $project->id)->whereBetween('date', [$from, $latest])
            ->selectRaw('date, SUM(clicks) AS clicks, AVG(position) AS position')->groupBy('date')->get()->keyBy(fn ($r) => (string) $r->date);
        $labels = $clicks = $position = [];
        for ($i = $range - 1; $i >= 0; $i--) {
            $d = $end->subDays($i)->toDateString();
            $labels[] = $d;
            $clicks[] = isset($rows[$d]) ? (int) $rows[$d]->clicks : null;
            $position[] = isset($rows[$d]) ? round((float) $rows[$d]->position, 1) : null;
        }

        return ['labels' => $labels, 'clicks' => $clicks, 'position' => $position];
    }

    /** @param array<string, mixed> $f filters: q, intent, tracked, bucket, trend, tag */
    public function filtered(Project $project, array $f): Builder
    {
        $q = DB::table('keywords')->where('keywords.project_id', $project->id);
        $term = trim((string) ($f['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.addcslashes(mb_substr($term, 0, 200), '%_\\').'%';
            $q->where(fn ($w) => $w->where('keywords.keyword', 'like', $like)->orWhere('keywords.best_url', 'like', $like)->orWhere('keywords.target_url', 'like', $like));
        }
        if (in_array($f['intent'] ?? '', SearchIntent::values(), true)) {
            $q->where('keywords.intent', $f['intent']);
        }
        if (($f['tracked'] ?? '') === 'tracked') {
            $q->where('keywords.is_tracked', true);
        } elseif (($f['tracked'] ?? '') === 'untracked') {
            $q->where('keywords.is_tracked', false);
        }
        match ($f['bucket'] ?? '') {
            'top3' => $q->where('current_position', '<=', 3),
            'top10' => $q->where('current_position', '>', 3)->where('current_position', '<=', 10),
            'top20' => $q->where('current_position', '>', 10)->where('current_position', '<=', 20),
            'beyond' => $q->where('current_position', '>', 20),
            'none' => $q->whereNull('current_position'),
            default => null,
        };
        match ($f['trend'] ?? '') {
            'improving' => $q->whereNotNull('current_position')->whereRaw('previous_position - current_position >= ?', [self::MOVE]),
            'declining' => $q->whereNotNull('current_position')->whereRaw('current_position - previous_position >= ?', [self::MOVE]),
            'stable' => $q->whereNotNull('current_position')->where(fn ($w) => $w->whereNull('previous_position')->orWhereRaw('ABS(previous_position - current_position) < ?', [self::MOVE])),
            default => null,
        };
        $tag = trim((string) ($f['tag'] ?? ''));
        if ($tag !== '') {
            $q->whereRaw('JSON_CONTAINS(keywords.tags, JSON_QUOTE(?))', [mb_substr($tag, 0, 30)]);
        }

        return $q;
    }

    private function sortExpression(string $sort): string
    {
        return match ($sort) {
            'query' => 'keywords.keyword', 'intent' => 'keywords.intent', 'volume' => 'keywords.volume', 'difficulty' => 'keywords.difficulty', 'position' => 'keywords.current_position',
            'impressions' => 'keywords.current_impressions', 'ctr' => 'keywords.current_clicks / NULLIF(keywords.current_impressions, 0)', 'score' => 'top.top_score',
            'trend' => 'IF(keywords.current_position IS NULL OR keywords.previous_position IS NULL, NULL, keywords.previous_position - keywords.current_position)',
            default => 'keywords.current_clicks',
        };
    }

    /**
     * One page of the keyword table.
     *
     * @param  array<string, mixed>  $f
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, per: int}
     */
    public function rows(Project $project, array $f, string $sort, string $dir, int $page, int $per): array
    {
        $per = max(1, min($per, 100));
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'clicks';
        $asc = strtolower($dir) === 'asc';
        $query = $this->filtered($project, $f);
        $total = (int) (clone $query)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($page, $pages));

        if ($sort === 'score') {
            $query->leftJoinSub(DB::table('opportunities')->where('project_id', $project->id)->where('status', 'open')->groupBy('keyword_id')->selectRaw('keyword_id, MAX(score) AS top_score'), 'top', 'top.keyword_id', '=', 'keywords.id');
        }
        $expr = $this->sortExpression($sort);
        $items = $query->select('keywords.*')->orderByRaw("({$expr}) IS NULL")->orderByRaw($expr.($asc ? ' ASC' : ' DESC'))->orderBy('keywords.id')
            ->offset(($page - 1) * $per)->limit($per)->get();

        $ids = $items->pluck('id')->all();
        $top = $this->topOpportunities($ids);
        $spark = $this->sparklines($ids, $project);

        return ['rows' => $items->map(fn ($k) => $this->row($k, $top[$k->id] ?? null, $spark[$k->id] ?? []))->all(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per];
    }

    /** @param object $k a keywords row @param array<string, mixed>|null $top @param list<float> $spark @return array<string, mixed> */
    private function row(object $k, ?array $top, array $spark): array
    {
        $pos = $k->current_position === null ? null : round((float) $k->current_position, 1);
        $prev = $k->previous_position === null ? null : round((float) $k->previous_position, 1);

        return [
            'id' => (int) $k->id, 'query' => $k->keyword, 'intent' => $k->intent, 'intent_manual' => (bool) $k->intent_manual,
            'volume' => $k->volume === null ? null : (int) $k->volume, 'difficulty' => $k->difficulty === null ? null : (int) $k->difficulty,
            'position' => $pos, 'prev_position' => $prev, 'clicks' => (int) $k->current_clicks, 'impressions' => (int) $k->current_impressions,
            'prev_clicks' => (int) $k->previous_clicks, 'prev_impressions' => (int) $k->previous_impressions,
            'url' => $k->best_url ?? $k->target_url ?? '', 'target_url' => $k->target_url, 'tracked' => (bool) $k->is_tracked, 'tags' => json_decode((string) $k->tags, true) ?: [], 'source' => $k->source,
            'spark' => $spark, 'top' => $top,
        ];
    }

    /** @param list<int> $ids @return array<int, array{type: string, score: int}> */
    private function topOpportunities(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (DB::table('opportunities')->whereIn('keyword_id', $ids)->where('status', 'open')->orderByDesc('score')->get(['keyword_id', 'type', 'score']) as $o) {
            $out[$o->keyword_id] ??= ['type' => $o->type, 'score' => (int) $o->score];
        }

        return $out;
    }

    /** Last 30 daily positions of each keyword (oldest first) from the stored history. @param list<int> $ids @return array<int, list<float>> */
    private function sparklines(array $ids, Project $project): array
    {
        $latest = $this->sync->windows($project)['current']['to'] ?? null;
        if ($ids === [] || $latest === null) {
            return [];
        }
        $out = [];
        $from = CarbonImmutable::parse($latest)->subDays(29)->toDateString();
        foreach (DB::table('keyword_rankings')->whereIn('keyword_id', $ids)->whereBetween('date', [$from, $latest])->orderBy('date')->get(['keyword_id', 'position']) as $r) {
            $out[$r->keyword_id][] = round((float) $r->position, 1);
        }

        return $out;
    }

    /** One keyword with its history, ranking URLs, related keywords and opportunities. @return array<string, mixed> */
    public function detail(Project $project, Keyword $keyword): array
    {
        $attributes = $keyword->getAttributes();
        $attributes['tags'] = json_encode($keyword->tags ?? []);
        $row = $this->row((object) $attributes, null, []);
        $series = $this->series($project, $keyword);
        $opps = Opportunity::query()->where('keyword_id', $keyword->id)->where('status', 'open')->orderByDesc('score')->get();

        return $row + [
            'tags' => $keyword->tags ?? [], 'series' => $series, 'urls' => $this->rankingUrls($project, $keyword), 'related' => $this->related($project, $keyword),
            'opportunities' => $opps->map(fn (Opportunity $o) => $this->opportunity($o))->all(), 'provider_checked_at' => $keyword->provider_checked_at?->toDateString(),
        ];
    }

    /** Daily position and clicks for the last 90 days: the stored history, or (untracked keywords) read straight from the imported data. @return array{dates: list<string>, positions: list<float|null>, clicks: list<int|null>} */
    private function series(Project $project, Keyword $keyword): array
    {
        $latest = $this->sync->windows($project)['current']['to'] ?? null;
        if ($latest === null) {
            return ['dates' => [], 'positions' => [], 'clicks' => []];
        }
        $days = (int) config('seo.keywords.history_days');
        $end = CarbonImmutable::parse($latest);
        $from = $end->subDays($days - 1)->toDateString();
        $stored = DB::table('keyword_rankings')->where('keyword_id', $keyword->id)->whereBetween('date', [$from, $latest])->get(['date', 'position', 'clicks'])->keyBy(fn ($r) => (string) $r->date);
        if ($stored->isEmpty()) {
            $stored = DB::table('search_metrics')->where('project_id', $project->id)->where('query_hash', sha1($keyword->normalized))->where('search_appearance', '')->whereBetween('date', [$from, $latest])
                ->selectRaw('date, SUM(clicks) AS clicks, SUM(position * impressions) / NULLIF(SUM(impressions), 0) AS position')->groupBy('date')->get()->keyBy(fn ($r) => (string) $r->date);
        }
        $dates = $positions = $clicks = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = $end->subDays($i)->toDateString();
            $dates[] = $d;
            $positions[] = isset($stored[$d]) && $stored[$d]->position !== null ? round((float) $stored[$d]->position, 1) : null;
            $clicks[] = isset($stored[$d]) ? (int) $stored[$d]->clicks : null;
        }

        return ['dates' => $dates, 'positions' => $positions, 'clicks' => $clicks];
    }

    /** @return list<array{url: string, position: float, clicks: int, impressions: int}> */
    private function rankingUrls(Project $project, Keyword $keyword): array
    {
        $w = $this->sync->windows($project);
        if ($w === null) {
            return [];
        }

        return DB::table('search_metrics')->where('project_id', $project->id)->where('query_hash', sha1($keyword->normalized))->where('search_appearance', '')
            ->whereBetween('date', [$w['current']['from'], $w['current']['to']])->selectRaw('page_url, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / NULLIF(SUM(impressions), 0) AS position')
            ->groupBy('page_hash', 'page_url')->orderByDesc('impressions')->limit(25)->get()
            ->map(fn ($r) => ['url' => (string) $r->page_url, 'position' => round((float) $r->position, 1), 'clicks' => (int) $r->clicks, 'impressions' => (int) $r->impressions])->all();
    }

    /** Other keywords that rank with the same page (Search Console co-ranking queries). @return list<array{id: int, query: string}> */
    public function related(Project $project, Keyword $keyword): array
    {
        if ($keyword->best_url === null) {
            return [];
        }

        return Keyword::query()->where('project_id', $project->id)->where('id', '!=', $keyword->id)->where('best_url', $keyword->best_url)
            ->orderByDesc('current_impressions')->limit(6)->get(['id', 'keyword'])->map(fn ($k) => ['id' => (int) $k->id, 'query' => $k->keyword])->all();
    }

    /**
     * @param  array<string, mixed>  $f  type, priority, q, sort (score|gain)
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, per: int, gain: int, counts: array<string, int>}
     */
    public function opportunities(Project $project, array $f, int $page, int $per): array
    {
        $per = max(1, min($per, 100));
        $base = fn () => Opportunity::query()->where('project_id', $project->id)->where('status', 'open');
        $query = $base();
        if (in_array($f['type'] ?? '', Opportunity::TYPES, true)) {
            $query->where('type', $f['type']);
        }
        if (in_array($f['priority'] ?? '', ['high', 'medium', 'low'], true)) {
            $query->where('priority', $f['priority']);
        }
        $term = trim((string) ($f['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.addcslashes(mb_substr($term, 0, 200), '%_\\').'%';
            $query->where(fn ($w) => $w->where('query', 'like', $like)->orWhere('url', 'like', $like));
        }
        $total = (int) (clone $query)->count();
        $gain = (int) (clone $query)->sum('gain');
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($page, $pages));
        $order = ($f['sort'] ?? 'score') === 'gain' ? ['gain', 'score'] : ['score', 'gain'];
        $rows = $query->orderByDesc($order[0])->orderByDesc($order[1])->orderBy('id')->offset(($page - 1) * $per)->limit($per)->get();

        return [
            'rows' => $rows->map(fn (Opportunity $o) => $this->opportunity($o))->all(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per, 'gain' => $gain,
            'counts' => $base()->selectRaw('type, COUNT(*) AS n')->groupBy('type')->pluck('n', 'type')->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function opportunity(Opportunity $o): array
    {
        $m = (array) $o->metrics;

        return [
            'id' => $o->id, 'type' => $o->type, 'keyword_id' => $o->keyword_id, 'query' => $o->query, 'url' => $o->url ?? '', 'gain' => $o->gain, 'score' => $o->score, 'priority' => $o->priority,
            'evidence' => $o->evidence, 'action' => $o->action, 'impact' => $m['impact'] ?? null, 'confidence' => $m['confidence'] ?? null, 'ease' => $m['ease'] ?? null,
            'urls' => $o->type === 'cannibalization' ? array_map(fn ($u) => ['url' => $u['url'], 'position' => $u['position'], 'clicks' => $u['clicks'], 'impressions' => $u['impressions']], (array) ($m['urls'] ?? [])) : null,
        ];
    }
}
