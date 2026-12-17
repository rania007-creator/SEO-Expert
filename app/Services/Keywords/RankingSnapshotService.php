<?php

declare(strict_types=1);

namespace App\Services\Keywords;

use App\Models\Keyword;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ranking history (guide M6.3): one keyword_rankings row per tracked keyword and day with impressions, derived from search_metrics.
 * Idempotent: the unique key (keyword_id, date) makes a re-run overwrite the same rows. A day without impressions has no row (no invented position).
 */
class RankingSnapshotService
{
    /** Snapshot of all tracked keywords: the full history when a keyword has none yet, otherwise only the last `snapshot_days` days. */
    public function snapshotProject(Project $project): int
    {
        $latest = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')->max('date');
        if ($latest === null) {
            return 0;
        }
        $end = CarbonImmutable::parse((string) $latest);
        $recent = $end->subDays((int) config('seo.keywords.snapshot_days') - 1)->toDateString();
        $full = $end->subDays((int) config('seo.keywords.history_days') - 1)->toDateString();
        $with = DB::table('keyword_rankings')->where('project_id', $project->id)->distinct()->pluck('keyword_id')->flip();
        $written = 0;

        Keyword::query()->where('project_id', $project->id)->where('is_tracked', true)->orderBy('id')->chunkById(300, function ($keywords) use ($project, $end, $recent, $full, $with, &$written) {
            $fresh = $keywords->filter(fn (Keyword $k) => ! $with->has($k->id));
            $old = $keywords->filter(fn (Keyword $k) => $with->has($k->id));
            $written += $this->snapshot($project, $fresh->all(), $full, $end->toDateString());
            $written += $this->snapshot($project, $old->all(), $recent, $end->toDateString());
        });

        return $written;
    }

    /** Snapshot of the given keywords between two dates (inclusive). @param list<Keyword> $keywords */
    public function snapshot(Project $project, array $keywords, string $from, string $to): int
    {
        if ($keywords === []) {
            return 0;
        }
        $byHash = [];
        foreach ($keywords as $k) {
            $byHash[sha1($k->normalized)] = $k->id;
        }

        $days = $this->days($project, array_keys($byHash), $from, $to);

        $now = now()->toDateTimeString();
        $batch = [];
        $written = 0;
        foreach ($days as $key => $d) {
            [$hash, $date] = explode('|', $key, 2);
            $batch[] = [
                'keyword_id' => $byHash[$hash], 'project_id' => $project->id, 'date' => $date, 'position' => round($d['weighted'] / $d['impressions'], 2),
                'clicks' => $d['clicks'], 'impressions' => $d['impressions'], 'ctr' => $d['clicks'] / $d['impressions'], 'url' => $d['url'], 'created_at' => $now, 'updated_at' => $now,
            ];
            if (count($batch) >= 1000) {
                $written += $this->write($batch);
                $batch = [];
            }
        }

        return $written + $this->write($batch);
    }

    /**
     * One entry per query hash and day ("hash|date") with impressions: summed clicks and impressions, impression-weighted position sum and the page with the most impressions.
     *
     * @param  list<string>  $hashes
     * @return array<string, array{clicks: int, impressions: int, weighted: float, url: string|null, top: int}>
     */
    private function days(Project $project, array $hashes, string $from, string $to): array
    {
        $rows = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')
            ->whereIn('query_hash', $hashes)->whereBetween('date', [$from, $to])
            ->selectRaw('date, query_hash, page_url, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) AS weighted')
            ->groupBy('date', 'query_hash', 'page_hash', 'page_url')->get();

        $days = [];
        foreach ($rows as $r) {
            if ((int) $r->impressions <= 0) {
                continue;
            }
            $key = $r->query_hash.'|'.$r->date;
            $d = $days[$key] ?? ['clicks' => 0, 'impressions' => 0, 'weighted' => 0.0, 'url' => null, 'top' => 0];
            $d['clicks'] += (int) $r->clicks;
            $d['impressions'] += (int) $r->impressions;
            $d['weighted'] += (float) $r->weighted;
            if ((int) $r->impressions > $d['top']) {
                $d['top'] = (int) $r->impressions;
                $d['url'] = (string) $r->page_url;
            }
            $days[$key] = $d;
        }

        return $days;
    }

    /** @param list<array<string, mixed>> $batch */
    private function write(array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        DB::table('keyword_rankings')->upsert($batch, ['keyword_id', 'date'], ['position', 'clicks', 'impressions', 'ctr', 'url', 'updated_at']);

        return count($batch);
    }
}
