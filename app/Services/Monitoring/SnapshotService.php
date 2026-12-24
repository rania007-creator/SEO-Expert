<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\ActionStatus;
use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Models\Action;
use App\Models\Crawl;
use App\Models\CrawlScore;
use App\Models\Issue;
use App\Models\MetricSnapshot;
use App\Models\Project;
use App\Services\Google\SearchExplorer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Daily monitoring figures (guide M11.4) into `metric_snapshots`, one row per project and day: taking the same day again replaces the row,
 * so it is idempotent and late Google data simply fills in on the next run. Missing sources stay null ("no data"), never 0:
 *  - Search Console totals of that day (the same sums as the Google Data page, SearchExplorer::summary);
 *  - Google Analytics sessions and users of the "Organic Search" channel;
 *  - the latest analysed crawl finished by the end of that day: overall health score, pages answering 404/410 and 5xx, open issues;
 *  - actions completed that day.
 */
class SnapshotService
{
    public function __construct(private SearchExplorer $search) {}

    public function take(Project $project, CarbonImmutable $date): MetricSnapshot
    {
        $day = $date->toDateString();
        $search = $this->search->summary($project, $day, $day)['daily'][0] ?? null;
        $organic = DB::table('analytics_metrics')->where('project_id', $project->id)->where('kind', 'channel')->where('date', $day)->where('dimension', 'Organic Search')
            ->selectRaw('SUM(sessions) AS sessions, SUM(users) AS users, COUNT(*) AS n')->first();
        $hasAnalytics = DB::table('analytics_metrics')->where('project_id', $project->id)->where('date', $day)->exists();

        $crawl = Crawl::query()->where('project_id', $project->id)->where('status', CrawlStatus::Completed->value)->where('analysis_status', AnalysisStatus::Completed->value)
            ->where('finished_at', '<=', $date->endOfDay())->orderByDesc('id')->first();
        $pages = $crawl === null ? null : DB::table('pages')->where('crawl_id', $crawl->id)
            ->selectRaw('SUM(CASE WHEN status_code IN (404, 410) THEN 1 ELSE 0 END) AS e404, SUM(CASE WHEN status_code >= 500 THEN 1 ELSE 0 END) AS e5xx')->first();

        $values = [
            'clicks' => $search === null ? null : $search['clicks'],
            'impressions' => $search === null ? null : $search['impressions'],
            'ctr' => $search === null ? null : ($search['impressions'] > 0 ? round($search['clicks'] / $search['impressions'], 6) : 0.0),
            'avg_position' => $search === null ? null : $search['position'],
            'organic_users' => $hasAnalytics ? (int) ($organic->users ?? 0) : null,
            'sessions' => $hasAnalytics ? (int) ($organic->sessions ?? 0) : null,
            'health_score' => $crawl === null ? null : CrawlScore::query()->where('crawl_id', $crawl->id)->value('overall'),
            'errors_404' => $pages === null ? null : (int) $pages->e404,
            'errors_5xx' => $pages === null ? null : (int) $pages->e5xx,
            'issues_open' => $crawl === null ? null : Issue::query()->where('crawl_id', $crawl->id)->where('status', 'open')->count(),
            'actions_completed' => Action::query()->where('project_id', $project->id)->where('status', ActionStatus::Completed->value)
                ->whereBetween('completed_at', [$date->startOfDay(), $date->endOfDay()])->count(),
            'crawl_id' => $crawl?->id,
        ];

        return MetricSnapshot::query()->updateOrCreate(['project_id' => $project->id, 'date' => $day], $values);
    }

    /** Re-compute the days from $from to $to (inclusive). @return int days written */
    public function range(Project $project, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $n = 0;
        for ($d = $from->startOfDay(); $d->lte($to); $d = $d->addDay()) {
            $this->take($project, $d);
            $n++;
        }

        return $n;
    }
}
