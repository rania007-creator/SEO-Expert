<?php

declare(strict_types=1);

namespace App\Services\Keywords;

use App\Models\Keyword;
use App\Models\Opportunity;
use App\Models\Page;
use App\Models\Project;
use App\Services\Crawler\UrlNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Runs the detectors over the stored keyword figures, scores the results and stores them (guide M6.5).
 * Re-running refreshes the same rows (unique project + type + subject) and removes opportunities that are no longer detected, so there are never duplicates.
 */
class OpportunityService
{
    public function __construct(private KeywordSyncService $sync, private OpportunityScorer $scorer) {}

    /** @return int number of opportunities stored */
    public function detect(Project $project): int
    {
        $t = Thresholds::fromConfig();
        $seen = [];
        $started = now()->startOfSecond();
        $quick = new QuickWinDetector($t);
        $lowCtr = new LowCtrDetector($t);
        $trend = new TrendAnalyzer($t);
        $stored = 0;

        $crawled = $this->crawledUrls($project);

        Keyword::query()->where('project_id', $project->id)->where(fn ($q) => $q->where('current_impressions', '>', 0)->orWhere('previous_impressions', '>', 0))
            ->orderBy('id')->chunkById(1000, function ($keywords) use ($project, $quick, $lowCtr, $trend, $crawled, $started, &$stored, &$seen) {
                $rows = $keywords->map(fn (Keyword $k) => [
                    'id' => $k->id, 'query' => $k->keyword, 'url' => $k->best_url ?? $k->target_url, 'position' => $k->current_position, 'previous_position' => $k->previous_position,
                    'clicks' => $k->current_clicks, 'impressions' => $k->current_impressions, 'previous_clicks' => $k->previous_clicks, 'previous_impressions' => $k->previous_impressions,
                ])->all();
                $byQuery = [];
                foreach ($rows as $r) {
                    $byQuery[$r['query']] = $r['id'];
                }
                // Detectors work on rows; the keyword id travels with the query text.
                $current = array_values(array_filter($rows, fn ($r) => $r['position'] !== null));
                $found = array_merge($quick->detect($current), $lowCtr->detect($current), $trend->detect($rows));
                $keys = $this->store($project, $found, $byQuery, $crawled, $started);
                $stored += count($keys);
                $seen += $keys;
            });

        // Cannibalization is only reported for queries that are keywords (so "Open keyword" always works).
        $ids = $this->idsByQuery($project);
        $queries = array_values(array_filter($this->urlsPerQuery($project), fn (array $q) => isset($ids[$q['query']])));
        $keys = $this->store($project, (new CannibalizationDetector($t))->detect($queries), $ids, $crawled, $started);
        $stored += count($keys);
        $seen += $keys;

        // Opportunities that were not detected this time are gone (or fixed).
        $stale = Opportunity::query()->where('project_id', $project->id)->whereIn('type', Opportunity::TYPES)->get(['id', 'type', 'subject_hash'])
            ->filter(fn (Opportunity $o) => ! isset($seen[$o->type.'|'.$o->subject_hash]))->pluck('id')->all();
        foreach (array_chunk($stale, 500) as $ids) {
            Opportunity::query()->whereIn('id', $ids)->delete();
        }

        return $stored;
    }

    /**
     * @param  list<array<string, mixed>>  $found
     * @param  array<string, int>  $ids
     * @param  array<string, true>  $crawled
     * @return array<string, true> type|subject_hash of every stored opportunity
     */
    private function store(Project $project, array $found, array $ids, array $crawled, \DateTimeInterface $at): array
    {
        $batch = [];
        $seen = [];
        $now = now()->toDateTimeString();
        foreach ($found as $o) {
            $url = $o['url'] ?? null;
            $both = $url !== null && isset($crawled[$this->key($url)]);
            $gain = (int) round($o['gain']);
            $score = $this->scorer->score($o['type'], (float) $o['gain'], $both);
            $o['metrics']['impact'] = $this->scorer->impact((float) $o['gain']);
            $o['metrics']['confidence'] = $this->scorer->confidence($both);
            $o['metrics']['ease'] = $this->scorer->ease($o['type']);
            $hash = sha1($o['type'].'|'.mb_strtolower($o['query']));
            $seen[$o['type'].'|'.$hash] = true;
            $batch[] = [
                'project_id' => $project->id, 'keyword_id' => $ids[$o['query']] ?? null, 'type' => $o['type'], 'subject_hash' => $hash,
                'query' => mb_substr($o['query'], 0, 255), 'url' => $url, 'metrics' => json_encode($o['metrics'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'evidence' => $o['evidence'], 'action' => $o['action'],
                'gain' => $gain, 'score' => $score, 'priority' => $this->scorer->priority($score), 'status' => 'open', 'detected_at' => $at->format('Y-m-d H:i:s'), 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($batch, 500) as $chunk) {
            DB::table('opportunities')->upsert($chunk, ['project_id', 'type', 'subject_hash'], ['keyword_id', 'query', 'url', 'metrics', 'evidence', 'action', 'gain', 'score', 'priority', 'detected_at', 'updated_at']);
        }

        return $seen;
    }

    /** @return array<string, true> normalised URLs of the pages of the newest completed crawl */
    private function crawledUrls(Project $project): array
    {
        $crawl = DB::table('crawls')->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('id')->value('id');
        if ($crawl === null) {
            return [];
        }
        $out = [];
        foreach (Page::query()->where('crawl_id', $crawl)->pluck('normalized_url') as $url) {
            $out[$this->key((string) $url)] = true;
        }

        return $out;
    }

    private function key(string $url): string
    {
        return rtrim(UrlNormalizer::normalize($url) ?? $url, '/');
    }

    /** @return array<string, int> keyword id by normalised text */
    private function idsByQuery(Project $project): array
    {
        return Keyword::query()->where('project_id', $project->id)->where('current_impressions', '>', 0)->pluck('id', 'normalized')->all();
    }

    /** Queries with at least two URLs above the impression threshold in the current window. @return list<array{query: string, urls: list<array<string, mixed>>}> */
    private function urlsPerQuery(Project $project): array
    {
        $w = $this->sync->windows($project);
        if ($w === null) {
            return [];
        }
        $min = (int) config('seo.keywords.cannibalization_min_impressions');
        $rows = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')->whereBetween('date', [$w['current']['from'], $w['current']['to']])
            ->selectRaw('query_hash, MIN(query) AS q, page_url, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / NULLIF(SUM(impressions), 0) AS position')
            ->groupBy('query_hash', 'page_hash', 'page_url')->havingRaw('SUM(impressions) >= ?', [$min])->havingRaw("MIN(query) <> ''")->orderBy('query_hash')->cursor();

        $out = [];
        $hash = null;
        $group = ['query' => '', 'urls' => []];
        foreach ($rows as $r) {
            if ($r->query_hash !== $hash) {
                if (count($group['urls']) >= 2) {
                    $out[] = $group;
                }
                $hash = $r->query_hash;
                $group = ['query' => (string) $r->q, 'urls' => []];
            }
            $group['urls'][] = ['url' => (string) $r->page_url, 'position' => round((float) $r->position, 2), 'clicks' => (int) $r->clicks, 'impressions' => (int) $r->impressions];
        }
        if (count($group['urls']) >= 2) {
            $out[] = $group;
        }

        return $out;
    }
}
