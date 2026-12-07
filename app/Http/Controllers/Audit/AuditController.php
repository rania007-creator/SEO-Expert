<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Http\Controllers\Controller;
use App\Jobs\Audit\AnalyzeCrawlJob;
use App\Models\Crawl;
use App\Models\CrawlScore;
use App\Models\Page;
use App\Models\Project;
use App\Services\Audit\AuditComparison;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\RuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AuditController extends Controller
{
    use ResolvesAuditCrawl;

    public function __construct(private AuditLogger $audit, private RuleRegistry $registry) {}

    public function overview(Request $request, Project $project, AuditComparison $comparison): View
    {
        $this->authorize('view', $project);

        $crawl = $this->auditCrawl($request, $project);
        $analysed = $crawl !== null && $crawl->analysis_status === AnalysisStatus::Completed;
        $score = $analysed ? $crawl->score : null;

        $topIssues = collect();
        if ($analysed) {
            $topIssues = DB::table('issues')->where('crawl_id', $crawl->id)->where('status', 'open')
                ->selectRaw('rule_code, COUNT(*) AS total, MIN(FIELD(severity, "critical", "high", "medium", "low", "info")) AS severity_rank')
                ->groupBy('rule_code')->orderBy('severity_rank')->orderByDesc('total')->limit(5)->get();
        }

        // Score history: one point per analysed crawl, oldest first.
        $trend = CrawlScore::query()->where('project_id', $project->id)->whereNotNull('overall')
            ->latest('crawl_id')->limit(12)->get(['crawl_id', 'overall', 'technical', 'performance', 'created_at'])->reverse()->values();

        $vitals = $analysed ? Page::query()->where('crawl_id', $crawl->id)->whereNotNull('page_metrics')->orderBy('depth')->orderBy('id')->limit(10)->get(['id', 'url', 'page_metrics']) : collect();

        return view('audit.overview', [
            'project' => $project,
            'crawl' => $crawl,
            'analysed' => $analysed,
            'score' => $score,
            'topIssues' => $topIssues,
            'trend' => $trend,
            'comparison' => $analysed ? $comparison->compare($crawl) : null,
            'vitals' => $vitals,
            'registry' => $this->registry,
            'crawls' => $project->crawls()->where('status', CrawlStatus::Completed->value)->latest('id')->limit(30)->get(['id', 'started_at', 'created_at', 'analysis_status']),
            'notifications' => $request->user()->unreadNotifications()->where('data->project_id', $project->id)->latest()->limit(3)->get(),
            'canManage' => $request->user()->can('manage', $project),
            'groupWeights' => (array) config('seo.score.group_weights'),
        ]);
    }

    /** Runs the audit of a crawl again (after changing the thresholds, or when the first run failed). */
    public function analyze(Request $request, Project $project, Crawl $crawl): RedirectResponse
    {
        $this->authorize('manage', $project);

        if ($crawl->status !== CrawlStatus::Completed) {
            return back()->with('error', 'Only a completed crawl can be analysed.');
        }
        if ($crawl->analysis_status?->isActive()) {
            return back()->with('error', 'The audit of this crawl is already running.');
        }

        Crawl::whereKey($crawl->id)->update(['analysis_status' => AnalysisStatus::Queued->value, 'analysis_error' => null]);
        AnalyzeCrawlJob::dispatch($crawl->id);
        $this->audit->log('audit.requested', $project, [], [], ['crawl_id' => $crawl->id], subject: $crawl);

        return redirect()->route('audit.overview', [$project, 'crawl' => $crawl->id])->with('success', 'The audit was started again. This page updates when it is done.');
    }

    /** JSON status of the analysis, polled by the overview while it runs. */
    public function status(Project $project, Crawl $crawl)
    {
        $this->authorize('view', $project);

        return response()->json([
            'status' => $crawl->analysis_status?->value,
            'label' => $crawl->analysis_status?->label(),
            'finished' => ! ($crawl->analysis_status?->isActive() ?? false),
            'error' => $crawl->analysis_error,
        ])->header('Cache-Control', 'no-store');
    }

    public function dismissNotifications(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('view', $project);

        $request->user()->unreadNotifications()->where('data->project_id', $project->id)->update(['read_at' => now()]);

        return back();
    }
}
