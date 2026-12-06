<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Enums\CrawlStatus;
use App\Enums\CrawlTrigger;
use App\Exceptions\CrawlAlreadyRunningException;
use App\Exceptions\CrawlNotAllowedException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentProject;
use App\Models\Crawl;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Crawler\CrawlComparison;
use App\Services\Crawler\CrawlStarter;
use App\Services\Crawler\PageFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class CrawlController extends Controller
{
    public function __construct(private CrawlStarter $starter, private AuditLogger $audit) {}

    /** Sidebar entry: the crawls of the current (or only) project, otherwise a picker of the user's projects. */
    public function overview(Request $request): View|RedirectResponse
    {
        $projects = Project::query()->visibleTo($request->user())->orderBy('name')->get(['projects.id', 'projects.name', 'projects.domain', 'projects.status', 'projects.verified_at']);

        if ($request->boolean('all')) {
            // "All projects" chosen in the project dropdown: forget the current project and show the picker.
            $request->session()->forget(SetCurrentProject::SESSION_KEY);

            return view('crawls.overview', ['projects' => $projects]);
        }

        $currentId = $request->session()->get(SetCurrentProject::SESSION_KEY);
        $target = $projects->firstWhere('id', $currentId) ?? ($projects->count() === 1 ? $projects->first() : null);
        if ($target) {
            return redirect()->route('crawls.index', $target);
        }

        return view('crawls.overview', ['projects' => $projects]);
    }

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        // Nothing but the verification state is shown until the website is verified (decided on the server, per project).
        if (! $project->isVerified()) {
            return view('crawls.unverified', ['project' => $project]);
        }

        $filters = [
            'status' => in_array($request->query('status'), array_column(CrawlStatus::cases(), 'value'), true) ? (string) $request->query('status') : '',
            'trigger' => in_array($request->query('trigger'), array_column(CrawlTrigger::cases(), 'value'), true) ? (string) $request->query('trigger') : '',
            'from' => '',
            'to' => '',
        ];

        // Dates are validated on the server too: an invalid value is reported next to its field and is not applied.
        $validator = Validator::make($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:from'],
        ], [
            'from.date_format' => 'From date is not a valid date.',
            'from.before_or_equal' => 'From date cannot be in the future.',
            'to.date_format' => 'To date is not a valid date.',
            'to.before_or_equal' => 'To date cannot be in the future.',
            'to.after_or_equal' => 'To date cannot be earlier than From date.',
        ]);
        $errors = $validator->errors();
        $dateErrors = ['from' => $errors->first('from'), 'to' => $errors->first('to')];
        $rawFrom = is_string($request->query('from')) ? $request->query('from') : '';
        $rawTo = is_string($request->query('to')) ? $request->query('to') : '';
        $filters['from'] = ($dateErrors['from'] === '' && $dateErrors['to'] === '') ? $rawFrom : '';
        $filters['to'] = ($dateErrors['from'] === '' && $dateErrors['to'] === '') ? $rawTo : '';

        $active = $project->crawls()->whereIn('status', [CrawlStatus::Queued->value, CrawlStatus::Running->value])->latest('id')->first();

        return view('crawls.index', [
            'project' => $project,
            'crawls' => $project->crawls()->with('starter:id,name')
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['trigger'] !== '', fn ($q) => $q->where('trigger', $filters['trigger']))
                ->when($filters['from'], fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
                ->when($filters['to'], fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
                ->latest('id')->paginate(10)->withQueryString(),
            'filters' => $filters,
            'dateErrors' => $dateErrors,
            'rawDates' => ['from' => $rawFrom, 'to' => $rawTo],
            'statuses' => CrawlStatus::cases(),
            'triggers' => CrawlTrigger::cases(),
            'active' => $active,
            'pageCap' => $this->starter->pageCap($project),
            'depthCap' => (int) config('seo.crawler.max_depth'),
            'defaults' => ['pages' => (int) config('seo.crawler.default_pages'), 'depth' => (int) config('seo.crawler.default_depth')],
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);

        $cap = $this->starter->pageCap($project);
        $data = $request->validate([
            'max_pages' => ['required', 'integer', 'min:1', 'max:'.$cap],
            'max_depth' => ['required', 'integer', 'min:0', 'max:'.(int) config('seo.crawler.max_depth')],
            'include_sitemap' => ['nullable', 'boolean'],
        ]);
        $data['include_sitemap'] = $request->boolean('include_sitemap');

        try {
            $crawl = $this->starter->start($project, $request->user(), $data);
        } catch (CrawlNotAllowedException|CrawlAlreadyRunningException $e) {
            return redirect()->route('crawls.index', $project)->with('error', $e->getMessage());
        }

        return redirect()->route('crawls.show', [$project, $crawl])->with('success', 'Crawl started. This page shows its progress.');
    }

    public function show(Request $request, Project $project, Crawl $crawl, CrawlComparison $comparison): View
    {
        $this->authorize('view', $project);

        $filters = PageFilter::filters($request);
        [$sort, $direction] = PageFilter::sort($request);

        $query = $crawl->pages()->select([
            'id', 'crawl_id', 'url', 'status_code', 'fetch_error', 'blocked_by_robots', 'depth', 'title', 'is_indexable',
            'response_time_ms', 'word_count', 'inbound_links', 'in_sitemap', 'is_orphan', 'final_url',
        ]);

        $pages = PageFilter::apply($query, $filters)->orderBy($sort, $direction)->orderBy('id')->paginate(50)->withQueryString();

        $statusCounts = $crawl->pages()->selectRaw("CASE WHEN blocked_by_robots = 1 THEN 'blocked' WHEN status_code IS NULL THEN 'error' ELSE CONCAT(FLOOR(status_code / 100), 'xx') END AS bucket, COUNT(*) AS total")
            ->groupBy('bucket')->pluck('total', 'bucket');

        return view('crawls.show', [
            'project' => $project,
            'crawl' => $crawl->load('starter:id,name'),
            'pages' => $pages,
            'filters' => $filters,
            'sort' => $sort,
            'direction' => $direction,
            'statusCounts' => $statusCounts,
            'comparison' => $crawl->status === CrawlStatus::Completed ? $comparison->compare($crawl) : null,
            'canManage' => $request->user()->can('manage', $project),
        ]);
    }

    public function progress(Project $project, Crawl $crawl): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json([
            'status' => $crawl->status->value,
            'label' => $crawl->status->label(),
            'finished' => $crawl->status->isFinished(),
            'progress' => $crawl->progress_pct,
            'pages_crawled' => $crawl->pages_crawled,
            'pages_found' => $crawl->pages_found,
            'queue_size' => $crawl->queue_size,
            'errors' => $crawl->errors_count,
            'elapsed_seconds' => $crawl->durationSeconds(),
            'error_message' => $crawl->error_message,
        ])->header('Cache-Control', 'no-store');
    }

    public function cancel(Request $request, Project $project, Crawl $crawl): RedirectResponse
    {
        $this->authorize('manage', $project);

        // A queued crawl has no worker yet, so cancelling it also frees the project lock. A running crawl keeps the
        // lock until its worker notices the status at the next batch and stops (partial pages are kept).
        $updated = Crawl::query()->whereKey($crawl->id)->where('status', CrawlStatus::Queued->value)
            ->update(['status' => CrawlStatus::Cancelled->value, 'active_project_id' => null, 'finished_at' => now()]);
        if ($updated === 0) {
            $updated = Crawl::query()->whereKey($crawl->id)->where('status', CrawlStatus::Running->value)
                ->update(['status' => CrawlStatus::Cancelled->value]);
        }

        if ($updated === 0) {
            return back()->with('error', 'This crawl has already finished.');
        }

        $this->audit->log('crawl.cancelled', $project, [], ['pages_crawled' => $crawl->pages_crawled], ['crawl_id' => $crawl->id], subject: $crawl);

        return redirect()->route('crawls.show', [$project, $crawl])->with('success', 'Crawl cancelled. The pages crawled so far were kept.');
    }
}
