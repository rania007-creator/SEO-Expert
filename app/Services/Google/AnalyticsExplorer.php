<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

/** Server-side aggregation of the organic Analytics data (M5.8): totals, daily series, landing pages, sources, channels. */
class AnalyticsExplorer
{
    public function hasData(Project $project): bool
    {
        return DB::table('analytics_metrics')->where('project_id', $project->id)->exists();
    }

    /**
     * @return array{totals: array{users: int, sessions: int, engaged: int, engagement_rate: float, conversions: int}, daily: list<array{date: string, sessions: int, users: int, engaged: int, conversions: int}>}
     */
    public function summary(Project $project, string $from, string $to): array
    {
        $rows = DB::table('analytics_metrics')->where('project_id', $project->id)->where('kind', 'total')->whereBetween('date', [$from, $to])
            ->orderBy('date')->get(['date', 'sessions', 'users', 'engaged_sessions', 'conversions']);

        $daily = [];
        $t = ['users' => 0, 'sessions' => 0, 'engaged' => 0, 'conversions' => 0];
        foreach ($rows as $r) {
            $daily[] = ['date' => (string) $r->date, 'sessions' => (int) $r->sessions, 'users' => (int) $r->users, 'engaged' => (int) $r->engaged_sessions, 'conversions' => (int) $r->conversions];
            $t['users'] += (int) $r->users;
            $t['sessions'] += (int) $r->sessions;
            $t['engaged'] += (int) $r->engaged_sessions;
            $t['conversions'] += (int) $r->conversions;
        }
        $t['engagement_rate'] = $t['sessions'] > 0 ? $t['engaged'] / $t['sessions'] : 0.0;

        return ['totals' => $t, 'daily' => $daily];
    }

    /**
     * Landing pages or sources of the range, plus all channels (context).
     *
     * @return array{rows: list<array<string, mixed>>, channels: list<array{label: string, sessions: int}>}
     */
    public function tables(Project $project, string $dim, string $from, string $to, int $limit = 50): array
    {
        $kind = $dim === 'sources' ? 'source' : 'landing';
        $rows = DB::table('analytics_metrics')->where('project_id', $project->id)->where('kind', $kind)->whereBetween('date', [$from, $to])
            ->selectRaw('MIN(dimension) AS label, SUM(sessions) AS sessions, SUM(users) AS users, SUM(engaged_sessions) AS engaged, SUM(conversions) AS conversions')
            ->groupBy('dimension_hash')->orderByRaw('SUM(sessions) DESC, MIN(dimension) ASC')->limit($limit)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'sessions' => (int) $r->sessions, 'users' => (int) $r->users, 'engagement_rate' => $r->sessions > 0 ? (int) $r->engaged / (int) $r->sessions : 0.0, 'conversions' => (int) $r->conversions])->all();

        $channels = DB::table('analytics_metrics')->where('project_id', $project->id)->where('kind', 'channel')->whereBetween('date', [$from, $to])
            ->selectRaw('MIN(dimension) AS label, SUM(sessions) AS sessions')->groupBy('dimension_hash')->orderByRaw('SUM(sessions) DESC')->limit(10)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'sessions' => (int) $r->sessions])->all();

        return ['rows' => $rows, 'channels' => $channels];
    }
}
