<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Enums\CrawlStatus;
use App\Exceptions\CrawlAlreadyRunningException;
use App\Exceptions\CrawlNotAllowedException;
use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Crawler\CrawlComparison;
use App\Services\Crawler\CrawlStarter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CrawlController extends Controller
{
    public function __construct(private CrawlStarter $starter, private AuditLogger $audit) {}

    public function index(Project $project): View
    {
        $this->authorize('view', $project);

        $active = $project->crawls()->whereIn('status', [CrawlStatus::Queued->value, CrawlStatus::Running->value])->latest('id')->first();

        return view('crawls.index', [
            'project' => $project,
            'crawls' => $project->crawls()->with('starter:id,name')->latest('id')->paginate(10),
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

        $sorts = ['url', 'status_code', 'depth', 'response_time_ms', 'word_count', 'inbound_links', 'title'];
        $sort = in_array($request->query('sort'), $sorts, true) ? $request->query('sort') : 'depth';
        $direction = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
            'indexable' => (string) $request->query('indexable', ''),
            'depth' => (string) $request->query('depth', ''),
            'sitemap' => (string) $request->query('sitemap', ''),
            'orphan' => (string) $request->query('orphan', ''),
        ];

        $query = $crawl->pages()->select([
            'id', 'crawl_id', 'url', 'status_code', 'fetch_error', 'blocked_by_robots', 'depth', 'title', 'is_indexable',
            'response_time_ms', 'word_count', 'inbound_links', 'in_sitemap', 'is_orphan', 'final_url',
        ]);

        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';
        $query
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('url', 'like', $like($filters['q']))->orWhere('title', 'like', $like($filters['q']))))
            ->when($filters['status'] !== '', fn ($q) => match ($filters['status']) {
                '2xx', '3xx', '4xx', '5xx' => $q->whereBetween('status_code', [(int) $filters['status'][0] * 100, (int) $filters['status'][0] * 100 + 99]),
                'error' => $q->whereNull('status_code')->where('blocked_by_robots', false),
                'blocked' => $q->where('blocked_by_robots', true),
                default => $q,
            })
            ->when($filters['indexable'] !== '', fn ($q) => $q->where('is_indexable', $filters['indexable'] === 'yes'))
            ->when(ctype_digit($filters['depth']), fn ($q) => $q->where('depth', (int) $filters['depth']))
            ->when($filters['sitemap'] !== '', fn ($q) => $q->where('in_sitemap', $filters['sitemap'] === 'yes'))
            ->when($filters['orphan'] !== '', fn ($q) => $q->where('is_orphan', $filters['orphan'] === 'yes'));

        $pages = $query->orderBy($sort, $direction)->orderBy('id')->paginate(50)->withQueryString();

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
