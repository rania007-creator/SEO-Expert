<?php

declare(strict_types=1);

namespace App\Services\Keywords;

use App\Models\Keyword;
use App\Models\Project;
use App\Services\Content\IntentClassifier;
use App\Services\Google\MetricNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keyword ingestion and current metrics (guide M6.2).
 *  - createFromSearch(): every Search Console query with at least min_impressions impressions in the window (or the one before) becomes a
 *    keyword (source gsc). The newest `auto_track_limit` by impressions are tracked, the rest start untracked.
 *  - refreshMetrics(): recomputes the 28-day figures, the previous 28 days and the best URL of existing keywords from search_metrics.
 * Everything is derived from imported data; nothing is estimated. The windows end on the newest imported day (Search Console is days late).
 */
class KeywordSyncService
{
    public function __construct(private IntentClassifier $classifier) {}

    /** @return array{current: array{from: string, to: string}, previous: array{from: string, to: string}}|null null when nothing is imported yet */
    public function windows(Project $project): ?array
    {
        $latest = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')->max('date');
        if ($latest === null) {
            return null;
        }
        $days = max(1, (int) config('seo.keywords.window_days'));
        $end = CarbonImmutable::parse((string) $latest);

        return [
            'current' => ['from' => $end->subDays($days - 1)->toDateString(), 'to' => $end->toDateString()],
            'previous' => ['from' => $end->subDays(2 * $days - 1)->toDateString(), 'to' => $end->subDays($days)->toDateString()],
        ];
    }

    /** Full refresh used after a sync, nightly and on demand: new queries become keywords, then every keyword gets fresh figures. @return array{created: int, updated: int} */
    public function sync(Project $project): array
    {
        $created = $this->createFromSearch($project);
        $updated = $this->refreshMetrics($project);

        return ['created' => $created, 'updated' => $updated];
    }

    public function createFromSearch(Project $project): int
    {
        $w = $this->windows($project);
        if ($w === null) {
            return 0;
        }
        $limit = (int) config('seo.keywords.max_per_project');
        $existing = Keyword::query()->where('project_id', $project->id)->count();
        $tracked = Keyword::query()->where('project_id', $project->id)->where('is_tracked', true)->count();
        $autoTrack = (int) config('seo.keywords.auto_track_limit');
        $context = IntentClassifier::contextFor($project);
        $min = (int) config('seo.keywords.min_impressions');
        $created = 0;
        $batch = [];

        $rows = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')
            ->whereBetween('date', [$w['previous']['from'], $w['current']['to']])
            ->selectRaw('MIN(query) AS q, SUM(impressions) AS impressions')
            ->groupBy('query_hash')->havingRaw('SUM(impressions) >= ?', [$min])->havingRaw("MIN(query) <> ''")
            ->orderByDesc('impressions')->orderBy('q')->cursor();

        $now = now()->toDateTimeString();
        foreach ($rows as $row) {
            if ($existing + count($batch) + $created >= $limit) {
                break;
            }
            $text = mb_substr((string) $row->q, 0, 255);
            $normalized = MetricNormalizer::query($text);
            if ($normalized === '') {
                continue;
            }
            $isTracked = $tracked < $autoTrack;
            $tracked += $isTracked ? 1 : 0;
            $batch[] = [
                'project_id' => $project->id, 'keyword' => $text, 'normalized' => $normalized, 'intent' => $this->classifier->classify($normalized, $context)?->value,
                'source' => 'gsc', 'is_tracked' => $isTracked, 'tags' => '[]', 'created_at' => $now, 'updated_at' => $now,
            ];
            if (count($batch) >= 500) {
                $created += DB::table('keywords')->insertOrIgnore($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $created += DB::table('keywords')->insertOrIgnore($batch);
        }

        return $created;
    }

    /** Recomputes the figures of every keyword (or only `$ids`). Returns the number of keywords written. @param list<int>|null $ids */
    public function refreshMetrics(Project $project, ?array $ids = null): int
    {
        $w = $this->windows($project);
        $query = Keyword::query()->where('project_id', $project->id)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids));
        $written = 0;

        $query->orderBy('id')->chunkById(500, function ($keywords) use ($project, $w, &$written) {
            $written += $this->refreshChunk($project, $w, $keywords->all());
        });

        return $written;
    }

    /** @param array<string, array<string, string>>|null $w @param list<Keyword> $keywords */
    private function refreshChunk(Project $project, ?array $w, array $keywords): int
    {
        [$stats, $urls] = $w === null ? [[], []] : $this->aggregate($project, $w, array_map(fn (Keyword $k) => sha1($k->normalized), $keywords));

        $written = 0;
        foreach ($keywords as $k) {
            $hash = sha1($k->normalized);
            $s = $stats[$hash] ?? ['c_clicks' => 0, 'c_impr' => 0, 'c_w' => 0.0, 'p_clicks' => 0, 'p_impr' => 0, 'p_w' => 0.0, 'last' => null];
            $k->forceFill([
                'current_clicks' => $s['c_clicks'], 'current_impressions' => $s['c_impr'], 'current_position' => $s['c_impr'] > 0 ? round($s['c_w'] / $s['c_impr'], 2) : null,
                'previous_clicks' => $s['p_clicks'], 'previous_impressions' => $s['p_impr'], 'previous_position' => $s['p_impr'] > 0 ? round($s['p_w'] / $s['p_impr'], 2) : null,
                'best_url' => $urls[$hash][0] ?? null, 'last_seen_at' => $s['last'] ?? $k->last_seen_at?->toDateString(),
            ]);
            if ($k->isDirty()) {
                $k->save();
                $written++;
            }
        }

        return $written;
    }

    /**
     * Per query hash: both windows' clicks, impressions and impression-weighted positions, plus the page with the most impressions.
     *
     * @param  array<string, array<string, string>>  $w
     * @param  list<string>  $hashes
     * @return array{0: array<string, array{c_clicks: int, c_impr: int, c_w: float, p_clicks: int, p_impr: int, p_w: float, last: string|null}>, 1: array<string, array{0: string, 1: int}>}
     */
    private function aggregate(Project $project, array $w, array $hashes): array
    {
        $cur = $w['current']['from'];
        $rows = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')
            ->whereIn('query_hash', $hashes)->whereBetween('date', [$w['previous']['from'], $w['current']['to']])
            ->selectRaw('query_hash, page_url, '
                .'SUM(CASE WHEN date >= ? THEN clicks ELSE 0 END) AS c_clicks, SUM(CASE WHEN date >= ? THEN impressions ELSE 0 END) AS c_impr, SUM(CASE WHEN date >= ? THEN position * impressions ELSE 0 END) AS c_w, '
                .'SUM(CASE WHEN date < ? THEN clicks ELSE 0 END) AS p_clicks, SUM(CASE WHEN date < ? THEN impressions ELSE 0 END) AS p_impr, SUM(CASE WHEN date < ? THEN position * impressions ELSE 0 END) AS p_w, MAX(date) AS last_day',
                [$cur, $cur, $cur, $cur, $cur, $cur])
            ->groupBy('query_hash', 'page_hash', 'page_url')->get();

        $stats = [];
        $urls = [];
        foreach ($rows as $r) {
            $hash = (string) $r->query_hash;
            $s = $stats[$hash] ?? ['c_clicks' => 0, 'c_impr' => 0, 'c_w' => 0.0, 'p_clicks' => 0, 'p_impr' => 0, 'p_w' => 0.0, 'last' => null];
            $s['c_clicks'] += (int) $r->c_clicks;
            $s['c_impr'] += (int) $r->c_impr;
            $s['c_w'] += (float) $r->c_w;
            $s['p_clicks'] += (int) $r->p_clicks;
            $s['p_impr'] += (int) $r->p_impr;
            $s['p_w'] += (float) $r->p_w;
            $s['last'] = $s['last'] === null ? (string) $r->last_day : max($s['last'], (string) $r->last_day);
            $stats[$hash] = $s;
            $score = (int) $r->c_impr > 0 ? (int) $r->c_impr : (int) $r->p_impr;
            if ($score > 0 && $score > ($urls[$hash][1] ?? 0)) {
                $urls[$hash] = [(string) $r->page_url, $score];
            }
        }

        return [$stats, $urls];
    }
}
