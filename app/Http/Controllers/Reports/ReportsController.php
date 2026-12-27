<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreReportRequest;
use App\Models\AlertPreference;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Report;
use App\Services\Audit\AuditLogger;
use App\Services\Dashboard\DashboardService;
use App\Services\Reports\ReportBranding;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportScheduler;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports page (guide M12.4–M12.6, M12.9). Every member can see the history and download a ready report (`view`); generating, regenerating,
 * deleting and sharing need `manage` (owner, SEO manager). A report of another project is a 404, like every foreign id.
 */
class ReportsController extends Controller
{
    public function __construct(private ReportService $reports, private DashboardService $dashboard, private ReportBranding $branding) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('reports.index', ['project' => $project, 'rp' => $this->page($request, $project)]);
    }

    /** History and schedules, for polling while a report is being generated. */
    public function data(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json(['reports' => $this->rows($project), 'schedules' => ReportSchedulesController::rows($project), 'in_flight' => $this->reports->inFlight($project)]);
    }

    public function store(StoreReportRequest $request, Project $project): JsonResponse
    {
        $report = $this->reports->create($project, $request->user(), $request->validated());

        return response()->json(['report' => self::row($report->refresh()->load('user')), 'message' => __('Report queued. It is built in the background.')], 201);
    }

    public function download(Request $request, Project $project, Report $report, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('view', $project);
        $this->owned($project, $report);
        abort_unless($report->status === ReportStatus::Ready && $report->file_path !== null && Storage::disk(ReportService::DISK)->exists($report->file_path), 404);
        $audit->logSafely('report.downloaded', $project, [], [], ['title' => $report->title], $report, $request->user());

        return Storage::disk(ReportService::DISK)->download($report->file_path, $report->filename(), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function regenerate(Request $request, Project $project, Report $report): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->owned($project, $report);

        return response()->json(['report' => self::row($this->reports->regenerate($report, $request->user())->load('user')), 'message' => __('Report queued again.')]);
    }

    public function destroy(Request $request, Project $project, Report $report): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->owned($project, $report);
        $this->reports->delete($report, $request->user());

        return response()->json(['message' => __('Report deleted.')]);
    }

    public function share(Request $request, Project $project, Report $report): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->owned($project, $report);
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:'.(int) config('seo.reports.share_max_days', 90)]])['days'];
        abort_unless($report->status === ReportStatus::Ready, 422, __('Only a ready report can be shared.'));

        return response()->json($this->reports->share($report, $request->user(), $days) + ['report' => self::row($report->refresh()->load('user')), 'message' => __('Link created. Copy it now: it is shown only once.')]);
    }

    public function revokeShare(Request $request, Project $project, Report $report): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->owned($project, $report);
        $this->reports->revokeShare($report, $request->user());

        return response()->json(['report' => self::row($report->refresh()->load('user')), 'message' => __('Link revoked. It no longer opens the report.')]);
    }

    /** A member's own choice to receive scheduled reports by e-mail (every member, `view`). */
    public function subscription(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        $on = (bool) $request->validate(['email' => ['required', 'boolean']])['email'];
        ReportScheduler::setOptIn((int) $request->user()->id, $project, $on);

        return response()->json(['opted_in' => $on, 'message' => $on ? __('You will receive scheduled reports of this project by e-mail.') : __('You will no longer receive scheduled reports by e-mail.')]);
    }

    /** @return array<string, mixed> */
    public static function row(Report $r): array
    {
        return [
            'id' => $r->id, 'title' => $r->title, 'period_start' => $r->period_start->toDateString(), 'period_end' => $r->period_end->toDateString(),
            'status' => $r->status->value, 'sections' => (array) $r->sections, 'pages' => (int) ($r->pages ?? 0),
            'size_kb' => (int) ceil(((int) ($r->file_size ?? 0)) / 1024), 'by' => $r->user_id !== null ? $r->user->name : ($r->schedule !== null ? __('Scheduled') : __('Former member')),   // user_id becomes null when the user is deleted
            'created' => $r->created_at->toIso8601String(), 'error' => $r->error, 'notes' => (string) ($r->notes ?? ''),
            'share' => $r->shareActive() ? ['active' => true, 'expires' => $r->share_expires_at->toIso8601String(), 'views' => $r->share_views] : null,
            'scheduled' => $r->schedule !== null,
            'download_url' => $r->status === ReportStatus::Ready ? route('reports.download', ['project' => $r->project_id, 'report' => $r->id]) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(Project $project): array
    {
        return Report::query()->with('user:id,name')->where('project_id', $project->id)->latest('id')->limit(300)->get()->map(fn (Report $r) => self::row($r))->all();
    }

    private function owned(Project $project, Report $report): void
    {
        abort_unless($report->project_id === $project->id, 404);
    }

    /** The `$rp` array the Reports page reads (same shape as the former sample data, docs/MODULE12_FRONTEND.md). @return array<string, mixed> */
    private function page(Request $request, Project $project): array
    {
        $user = $request->user();
        $summary = $this->dashboard->summary($project);
        $p28 = $summary['performance']['28'] ?? null;
        $optedIn = ReportScheduler::optedIn((int) $user->id, $project);
        $branding = $this->branding->get($project);
        $members = $project->memberships()->with('user:id,name')->get()->filter(fn (ProjectUser $m) => $m->user !== null)->sortBy(fn (ProjectUser $m) => $m->user->name)->values();
        $opted = AlertPreference::query()->where('project_id', $project->id)->where('type', ReportScheduler::PREFERENCE_TYPE)->where('email_enabled', true)->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        return [
            'project' => ['domain' => $project->domain],
            'meta' => [
                'max_in_flight' => (int) config('seo.reports.max_in_flight', 2), 'max_title' => (int) config('seo.reports.max_title', 120), 'max_notes' => (int) config('seo.reports.max_notes', 1000),
                'max_days' => (int) config('seo.reports.max_days', 366), 'share_default_days' => (int) config('seo.reports.share_default_days', 14),
                'share_max_days' => (int) config('seo.reports.share_max_days', 90), 'retention_days' => (int) config('seo.reports.retention_days', 365),
                'logo_max_kb' => (int) config('seo.reports.logo_max_kb', 2048), 'today' => now()->toDateString(),
            ],
            'sections' => ReportBuilder::catalogue(),
            'statuses' => ['queued' => __('Queued'), 'generating' => __('Generating'), 'ready' => __('Ready'), 'failed' => __('Failed')],
            'members' => $members->map(fn (ProjectUser $m) => ['id' => (int) $m->user_id, 'name' => $m->user->name, 'role' => $m->role->label(), 'opted_in' => in_array((int) $m->user_id, $opted, true)])->all(),
            'facts' => [
                'clicks' => (int) ($p28['current']['clicks'] ?? 0), 'clicks_change' => $p28['deltas']['clicks'] ?? null, 'impressions' => (int) ($p28['current']['impressions'] ?? 0),
                'impressions_change' => $p28['deltas']['impressions'] ?? null, 'ctr' => (float) ($p28['current']['ctr'] ?? 0), 'position' => (float) ($p28['current']['position'] ?? 0),
                'health' => $summary['health']['score'] ?? null, 'health_change' => isset($summary['health']['score'], $summary['health']['previous']) ? $summary['health']['score'] - $summary['health']['previous'] : null,
                'critical' => (int) ($summary['issues']['critical'] ?? 0), 'ranking' => (int) ($summary['keywords']['ranking'] ?? 0), 'top10' => (int) ($summary['keywords']['top10'] ?? 0),
                'quick_wins' => count($summary['keywords']['quick_wins'] ?? []), 'pages' => (int) (collect($summary['summary'] ?? [])->firstWhere('key', 'pages')['value'] ?? 0),
                'has_search' => (bool) ($summary['meta']['sources']['search_console'] ?? false),
            ],
            'reports' => $this->rows($project),
            'schedules' => ReportSchedulesController::rows($project),
            'branding' => ['title' => $branding['title'], 'subtitle' => $branding['subtitle'], 'accent' => $branding['accent'], 'prepared_by' => $branding['prepared_by'], 'client' => $branding['client'],
                'logo_name' => $branding['has_logo'] ? __('Current logo') : null, 'logo_url' => $branding['has_logo'] ? route('reports.branding.logo', $project) : null,
                'show_credit' => true, 'can_hide_credit' => $branding['can_hide_credit']],
            'me' => ['id' => (int) $user->id, 'opted_in' => $optedIn],
            'can_manage' => (bool) $user->can('manage', $project),
            'open' => $request->integer('report') ?: null,
            'urls' => [
                'base' => route('reports.index', $project), 'data' => route('reports.data', $project), 'store' => route('reports.store', $project),
                'schedules' => route('reports.schedules.store', $project), 'branding' => route('reports.branding.update', $project),
                'logo' => route('reports.branding.logo.store', $project), 'subscription' => route('reports.subscription', $project),
            ],
        ];
    }
}
