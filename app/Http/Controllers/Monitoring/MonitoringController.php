<?php

declare(strict_types=1);

namespace App\Http\Controllers\Monitoring;

use App\Enums\ActionStatus;
use App\Http\Controllers\Controller;
use App\Models\Action;
use App\Models\Alert;
use App\Models\KeyPageCheck;
use App\Models\MetricSnapshot;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Module 11 (M11.9): the Monitoring page. Trends from `metric_snapshots` (clicks, impressions, CTR, position, organic traffic, health score,
 * errors) for a date range with an optional comparison with the period before, markers for completed actions, open alerts and key pages with a
 * problem. Read only; every member may view it.
 */
class MonitoringController extends Controller
{
    public const RANGES = [28, 90, 180];

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);
        $days = in_array((int) $request->query('days'), self::RANGES, true) ? (int) $request->query('days') : 28;
        $compare = $request->boolean('compare');
        $to = CarbonImmutable::now()->startOfDay();
        $from = $to->subDays($days - 1);
        $prevTo = $from->subDay();
        $prevFrom = $prevTo->subDays($days - 1);

        $rows = MetricSnapshot::query()->where('project_id', $project->id)->whereBetween('date', [$prevFrom->toDateString(), $to->toDateString()])->orderBy('date')->get()
            ->keyBy(fn (MetricSnapshot $s) => $s->date->toDateString());
        $series = fn (CarbonImmutable $start, string $field) => collect(range(0, $days - 1))->map(fn ($i) => $rows->get($start->addDays($i)->toDateString())?->{$field})->all();
        $fields = ['clicks', 'impressions', 'ctr', 'avg_position', 'organic_users', 'sessions', 'health_score', 'errors_404', 'errors_5xx', 'issues_open', 'actions_completed'];
        $current = $previous = [];
        foreach ($fields as $f) {
            $current[$f] = $series($from, $f);
            $previous[$f] = $series($prevFrom, $f);
        }

        $markers = Action::query()->where('project_id', $project->id)->where('status', ActionStatus::Completed->value)
            ->whereBetween('completed_at', [$from->startOfDay(), $to->endOfDay()])->orderBy('completed_at')->limit(100)
            ->get(['id', 'title', 'completed_at', 'verification_status'])
            ->map(fn (Action $a) => ['id' => $a->id, 'title' => $a->title, 'date' => $a->completed_at?->toDateString(), 'verification' => $a->verification_status])->all();

        return view('monitoring.index', [
            'project' => $project, 'days' => $days, 'compare' => $compare, 'ranges' => self::RANGES,
            'labels' => collect(range(0, $days - 1))->map(fn ($i) => $from->addDays($i)->toDateString())->all(),
            'current' => $current, 'previous' => $previous, 'markers' => $markers,
            'totals' => ['now' => $this->totals($current), 'before' => $this->totals($previous)],
            'hasData' => $rows->isNotEmpty(),
            'alerts' => Alert::query()->where('project_id', $project->id)->where('status', '!=', 'resolved')->orderByRaw("FIELD(severity, 'critical', 'warning', 'info')")->latest('last_triggered_at')->limit(5)->get(),
            'keyPages' => KeyPageCheck::query()->where('project_id', $project->id)->whereNotNull('problem')->orderByDesc('clicks_28d')->limit(20)->get(),
            'keyPagesChecked' => KeyPageCheck::query()->where('project_id', $project->id)->max('checked_at'),
        ]);
    }

    /**
     * @param  array<string, list<int|float|null>>  $s
     * @return array<string, int|float|null>
     */
    private function totals(array $s): array
    {
        $sum = fn (string $f) => ($v = array_filter($s[$f], fn ($x) => $x !== null)) === [] ? null : array_sum($v);
        $last = fn (string $f) => ($v = array_values(array_filter($s[$f], fn ($x) => $x !== null))) === [] ? null : end($v);
        $clicks = $sum('clicks');
        $impr = $sum('impressions');
        $weighted = 0.0;
        foreach ($s['avg_position'] as $i => $p) {
            $weighted += $p !== null && $s['impressions'][$i] !== null ? $p * $s['impressions'][$i] : 0;
        }

        return [
            'clicks' => $clicks, 'impressions' => $impr, 'ctr' => $impr ? $clicks / $impr : null, 'position' => $impr ? round($weighted / $impr, 1) : null,
            'organic_users' => $sum('organic_users'), 'sessions' => $sum('sessions'), 'health_score' => $last('health_score'),
            'errors_404' => $last('errors_404'), 'errors_5xx' => $last('errors_5xx'), 'actions_completed' => $sum('actions_completed'),
        ];
    }
}
