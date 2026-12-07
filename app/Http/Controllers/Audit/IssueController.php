<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Enums\IssueGroup;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\IssueFilter;
use App\Services\Audit\RuleRegistry;
use App\Services\Audit\ScoreCalculator;
use App\Support\BackLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class IssueController extends Controller
{
    use ResolvesAuditCrawl;

    public const RULE_SORTS = ['severity', 'affected', 'rule'];

    public function __construct(private AuditLogger $audit, private RuleRegistry $registry) {}

    /** Issue types of one crawl, each with the number of affected pages. */
    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        $crawl = $this->auditCrawl($request, $project);
        $filters = IssueFilter::filters($request);
        $sort = in_array($request->query('sort'), self::RULE_SORTS, true) ? (string) $request->query('sort') : 'severity';
        $direction = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $rules = null;
        if ($crawl !== null) {
            $query = IssueFilter::apply(Issue::query()->where('crawl_id', $crawl->id), $filters)
                ->selectRaw('rule_code, `group`, COUNT(*) AS total, SUM(status = "open") AS open_count, SUM(status = "ignored") AS ignored_count, SUM(is_regression = 1) AS regressed_count,
                    COUNT(DISTINCT IFNULL(page_id, -id)) AS affected_pages, MIN(FIELD(severity, "critical", "high", "medium", "low", "info")) AS severity_rank')
                ->groupBy('rule_code', 'group');
            match ($sort) {
                'affected' => $query->orderBy('affected_pages', $direction),
                'rule' => $query->orderBy('rule_code', $direction),
                default => $query->orderBy('severity_rank', $direction)->orderByDesc('affected_pages'),
            };
            $rules = $query->orderBy('rule_code')->paginate(15)->withQueryString();
        }

        return view('audit.issues', [
            'project' => $project, 'crawl' => $crawl, 'rules' => $rules, 'registry' => $this->registry,
            'filters' => $filters, 'sort' => $sort, 'direction' => $direction,
            'severities' => IssueSeverity::cases(), 'groups' => IssueGroup::cases(), 'statuses' => IssueStatus::cases(),
        ]);
    }

    /** One issue type: explanation, how to fix, and every affected page with its evidence. */
    public function rule(Request $request, Project $project, string $rule): View
    {
        $this->authorize('view', $project);
        abort_unless($this->registry->has($rule), 404);

        $crawl = $this->auditCrawl($request, $project);
        abort_if($crawl === null, 404);

        $filters = IssueFilter::filters($request);
        $filters['rule'] = $rule;
        $base = Issue::query()->where('crawl_id', $crawl->id)->where('rule_code', $rule);
        $issues = IssueFilter::apply(Issue::query()->where('crawl_id', $crawl->id)->with('page:id,crawl_id,url,status_code,depth'), $filters)
            ->orderByRaw("FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')")->orderBy('id')->paginate(25)->withQueryString();

        $origin = BackLink::carry($request, $project);
        $backUrl = BackLink::resolve($request, $project, route('audit.issues', [$project, 'crawl' => $crawl->id]));

        return view('audit.rule', [
            'origin' => $origin, 'backUrl' => $backUrl,
            'project' => $project, 'crawl' => $crawl, 'rule' => $this->registry->get($rule), 'issues' => $issues, 'filters' => $filters,
            'counts' => [
                'open' => (clone $base)->where('status', IssueStatus::Open->value)->count(),
                'ignored' => (clone $base)->where('status', IssueStatus::Ignored->value)->count(),
                'fixed' => (clone $base)->where('status', IssueStatus::Fixed->value)->count(),
            ],
            'statuses' => IssueStatus::cases(), 'severities' => IssueSeverity::cases(),
            'canManage' => $request->user()->can('manage', $project),
        ]);
    }

    public function ignore(Request $request, Project $project, Issue $issue): RedirectResponse
    {
        $this->authorize('manage', $project);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        if ($issue->status !== IssueStatus::Open) {
            return back()->with('error', 'Only an open issue can be ignored.');
        }

        $issue->forceFill(['status' => IssueStatus::Ignored->value, 'ignore_reason' => $data['reason'], 'ignored_by' => $request->user()->id, 'ignored_at' => now()])->save();
        $this->audit->log('issue.ignored', $project, ['status' => 'open'], ['status' => 'ignored'], ['rule' => $issue->rule_code, 'crawl_id' => $issue->crawl_id, 'reason' => $data['reason']], subject: $issue);
        $this->refreshScore($issue);

        return back()->with('success', 'The issue is ignored. It stays ignored while it is still present in later crawls.');
    }

    public function reopen(Request $request, Project $project, Issue $issue): RedirectResponse
    {
        $this->authorize('manage', $project);

        if ($issue->status !== IssueStatus::Ignored) {
            return back()->with('error', 'Only an ignored issue can be reopened.');
        }

        $issue->forceFill(['status' => IssueStatus::Open->value, 'ignore_reason' => null, 'ignored_by' => null, 'ignored_at' => null])->save();
        $this->audit->log('issue.reopened', $project, ['status' => 'ignored'], ['status' => 'open'], ['rule' => $issue->rule_code, 'crawl_id' => $issue->crawl_id], subject: $issue);
        $this->refreshScore($issue);

        return back()->with('success', 'The issue is open again.');
    }

    /** Ignore or reopen every issue of one type in one crawl. */
    public function bulk(Request $request, Project $project, string $rule): RedirectResponse
    {
        $this->authorize('manage', $project);
        abort_unless($this->registry->has($rule), 404);

        $data = $request->validate([
            'action' => ['required', 'in:ignore,reopen'],
            'reason' => ['required_if:action,ignore', 'nullable', 'string', 'min:3', 'max:500'],
        ]);
        $crawl = $this->auditCrawl($request, $project);
        abort_if($crawl === null, 404);

        $query = Issue::query()->where('crawl_id', $crawl->id)->where('rule_code', $rule);
        if ($data['action'] === 'ignore') {
            $count = (clone $query)->where('status', IssueStatus::Open->value)
                ->update(['status' => IssueStatus::Ignored->value, 'ignore_reason' => $data['reason'], 'ignored_by' => $request->user()->id, 'ignored_at' => now()]);
            $event = 'issue.ignored';
        } else {
            $count = (clone $query)->where('status', IssueStatus::Ignored->value)
                ->update(['status' => IssueStatus::Open->value, 'ignore_reason' => null, 'ignored_by' => null, 'ignored_at' => null]);
            $event = 'issue.reopened';
        }

        if ($count > 0) {
            $this->audit->log($event, $project, [], [], ['rule' => $rule, 'crawl_id' => $crawl->id, 'count' => $count, 'bulk' => true, 'reason' => $data['reason'] ?? null]);
            $this->refreshScore($crawl);
        }

        return back()->with('success', $count > 0 ? "$count issue(s) updated." : 'Nothing to change.');
    }

    /** Ignored issues do not lower the health score, so it is recomputed when the status changes. */
    private function refreshScore(Issue|Crawl $subject): void
    {
        $crawl = $subject instanceof Issue ? $subject->crawl : $subject;
        $pages = DB::table('pages')->where('crawl_id', $crawl->id)->where('blocked_by_robots', false)->count();
        app(ScoreCalculator::class)->store($crawl, $pages);
    }
}
