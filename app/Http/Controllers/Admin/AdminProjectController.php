<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\IssueStatus;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Project;
use App\Services\Access\PlanLimits;
use App\Services\Audit\AuditLogger;
use App\Support\AdminBack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * FR-50: every project of the platform, READ-ONLY. Only the summary fields below are shown: no pages, keywords,
 * recommendations, action values, integration details or credentials (decision C1/D1). No write route exists here.
 */
class AdminProjectController extends Controller
{
    public function __construct(private AuditLogger $audit, private PlanLimits $limits) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $owner = trim((string) $request->query('owner', ''));
        $status = in_array($request->query('status'), [...array_map(fn ($s) => $s->value, ProjectStatus::cases()), 'inactive'], true) ? (string) $request->query('status') : '';
        $verification = in_array($request->query('verification'), ['verified', 'unverified'], true) ? (string) $request->query('verification') : '';
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));
        $dateError = $from && $to && $to < $from;
        if ($dateError) {
            $to = null;
        }
        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';

        $projects = Project::query()
            ->with('owner:id,name,email')
            ->withMax('crawls', 'created_at')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', $like($q))->orWhere('domain', 'like', $like($q))))
            ->when($owner !== '', fn ($b) => $b->whereHas('owner', fn ($w) => $w->where('name', 'like', $like($owner))->orWhere('email', 'like', $like($owner))))
            ->when($status === 'inactive', fn ($b) => $b->whereNotNull('deactivated_at'))
            ->when($status !== '' && $status !== 'inactive', fn ($b) => $b->where('status', $status)->when($status === 'active', fn ($w) => $w->whereNull('deactivated_at')))
            ->when($verification === 'verified', fn ($b) => $b->whereNotNull('verified_at'))
            ->when($verification === 'unverified', fn ($b) => $b->whereNull('verified_at'))
            ->when($from, fn ($b, $d) => $b->whereHas('crawls', fn ($w) => $w->where('created_at', '>=', $d.' 00:00:00')))
            ->when($to, fn ($b, $d) => $b->whereHas('crawls', fn ($w) => $w->where('created_at', '<=', $d.' 23:59:59')))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('admin.projects', [
            'projects' => $projects, 'statuses' => ProjectStatus::cases(),
            'filters' => compact('q', 'owner', 'status', 'verification') + ['from' => $from, 'to' => $to], 'dateError' => $dateError,
        ]);
    }

    /** Summary shown in the modal of the project list (HTML fragment). Read-only, and written to the audit log like the page. */
    public function summary(int $target): View
    {
        return view('admin.partials.project-summary', $this->summaryData($target));
    }

    public function show(Request $request, int $target): View
    {
        return view('admin.project', $this->summaryData($target) + ['back' => AdminBack::url($request, 'admin.projects')]);
    }

    /** Platform-level switch. An inactive project cannot be crawled; nothing in it is changed or deleted. */
    public function setStatus(Request $request, int $target, string $state): RedirectResponse
    {
        abort_unless(in_array($state, ['active', 'inactive'], true), 404);
        $request->validate(['confirmed' => ['accepted']], ['confirmed.accepted' => 'Confirm the action first.']);
        $project = Project::query()->findOrFail($target);
        $inactive = $state === 'inactive';
        if (($project->deactivated_at !== null) !== $inactive) {
            $project->forceFill(['deactivated_at' => $inactive ? now() : null])->save();
            $this->audit->log($inactive ? 'admin.project_deactivated' : 'admin.project_activated', $project, ['inactive' => ! $inactive], ['inactive' => $inactive], ['project_name' => $project->name], $project);
        }

        return back()->with('success', $project->name.' is now '.$state.'.');
    }

    /** @return array<string, mixed> */
    private function summaryData(int $target): array
    {
        $project = Project::query()->findOrFail($target);
        $project->load('owner:id,name,email')->loadCount('memberships');
        $crawl = Crawl::query()->with('score')->where('project_id', $project->id)->latest('id')->first();

        $this->audit->log('admin.project_viewed', $project, meta: ['read_only' => true], subject: $project);

        return [
            'project' => $project,
            'crawl' => $crawl,
            'openIssues' => $crawl ? Issue::query()->where('crawl_id', $crawl->id)->where('status', IssueStatus::Open->value)->count() : null,
            'plan' => $project->owner ? $this->limits->planFor($project->owner) : null,
        ];
    }

    private function date(mixed $value): ?string
    {
        $v = is_string($value) ? trim($value) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
    }
}
