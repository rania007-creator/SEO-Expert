<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Page;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\RuleRegistry;
use App\Services\Content\Keywords;
use App\Services\OnPage\OnPageFilter;
use App\Services\OnPage\OnPageRunner;
use App\Services\OnPage\PageAnalyzer;
use App\Services\OnPage\SiteContext;
use App\Support\BackLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The "On-Page" tab: page table with scores and filters, the SEO checklist of one page, and its target keyword (guide M4.8). */
class OnPageController extends Controller
{
    use ResolvesAuditCrawl;

    public function __construct(private AuditLogger $audit, private RuleRegistry $registry) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        $crawl = $this->auditCrawl($request, $project);
        $filters = OnPageFilter::filters($request);
        [$sort, $direction] = OnPageFilter::sort($request);

        $pages = null;
        $summary = null;
        if ($crawl !== null) {
            $query = OnPageFilter::order(OnPageFilter::withIssueCount(OnPageFilter::apply(OnPageFilter::base($crawl->id), $filters)->select([
                'id', 'crawl_id', 'url', 'title', 'meta_description', 'h1_count', 'word_count', 'inbound_links', 'seo_score', 'target_keyword', 'is_indexable',
            ])), $sort, $direction);
            $pages = $query->paginate(25)->withQueryString();
            $summary = $crawl->siteFact('onpage');
        }

        return view('audit.onpage.index', [
            'project' => $project, 'crawl' => $crawl, 'pages' => $pages, 'summary' => $summary,
            'filters' => $filters, 'sort' => $sort, 'direction' => $direction, 'issueFilters' => OnPageFilter::ISSUES,
            'score' => $crawl?->score,
            'crawls' => $project->crawls()->where('status', 'completed')->latest('id')->limit(30)->get(['id', 'started_at', 'created_at']),
            'analysed' => $crawl !== null && $crawl->analysis_status?->value === 'completed',
            'projectKeywords' => Keywords::projectKeywords($project->settings),
        ]);
    }

    public function show(Request $request, Project $project, Crawl $crawl, Page $page, PageAnalyzer $analyzer, OnPageRunner $runner): View
    {
        $this->authorize('view', $project);
        abort_unless($page->crawl_id === $crawl->id && $page->isHtml() && ! $page->blocked_by_robots, 404);

        $site = SiteContext::build($crawl);
        $images = $runner->imageStats($page->id);
        $checks = $analyzer->checklist($page, $site, $images);
        $keyword = Keywords::forPage($page->target_keyword, $page->url, $site->projectKeywords);
        $intent = $analyzer->intentOf($page, $keyword, $site);

        $same = fn (string $column, ?string $value) => $value === null || trim($value) === '' ? collect()
            : Page::query()->where('crawl_id', $crawl->id)->where('id', '!=', $page->id)->where('is_indexable', true)->where('blocked_by_robots', false)
                ->whereRaw("LOWER(TRIM(`$column`)) = ?", [mb_strtolower(trim($value))])->orderBy('id')->limit(15)->get(['id', 'url', 'title']);

        $issues = Issue::query()->where('crawl_id', $crawl->id)->where('page_id', $page->id)->whereIn('group', ['on_page', 'content'])
            ->orderByRaw("FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')")->orderBy('id')->get();
        $near = $issues->firstWhere('rule_code', 'NEAR_DUPLICATE_CONTENT')?->evidence['similar_pages'] ?? [];

        $origin = BackLink::carry($request, $project);

        return view('audit.onpage.show', [
            'project' => $project, 'crawl' => $crawl, 'page' => $page, 'checks' => $checks, 'score' => $page->seo_score,
            'keyword' => $keyword, 'keywordIsOwn' => Keywords::clean($page->target_keyword) !== null, 'intent' => $intent, 'site' => $site, 'images' => $images,
            'imageRows' => $page->images()->orderBy('id')->limit(100)->get(), 'imagesTotal' => $page->images()->count(),
            'sameContent' => $same('content_hash', $page->content_hash), 'sameTitle' => $same('title', $page->title), 'sameMeta' => $same('meta_description', $page->meta_description),
            'nearDuplicates' => $near, 'issues' => $issues, 'registry' => $this->registry,
            'canEdit' => $request->user()->can('edit', $project),
            'origin' => $origin,
            'backUrl' => BackLink::resolve($request, $project, route('onpage.index', [$project, 'crawl' => $crawl->id])),
            'inbound' => DB::table('page_links')->where('to_page_id', $page->id)->where('is_internal', true)->count(),
            'passed' => count(array_filter($checks, fn ($c) => $c['status'] === PageAnalyzer::PASS)),
            'applicable' => count(array_filter($checks, fn ($c) => $c['status'] !== PageAnalyzer::NA)),
        ]);
    }

    /** Sets (or clears) the main keyword of one page. Owner, SEO manager and editor. */
    public function keyword(Request $request, Project $project, Crawl $crawl, Page $page, OnPageRunner $runner): RedirectResponse
    {
        $this->authorize('edit', $project);
        abort_unless($page->crawl_id === $crawl->id, 404);

        $data = $request->validate(['keyword' => ['nullable', 'string', 'max:120', 'regex:/^[^\x00-\x1F\x7F<>]*$/u']], [
            'keyword.max' => 'Use at most 120 characters.',
            'keyword.regex' => 'The keyword cannot contain line breaks, control characters or the characters < and >.',
        ]);
        $keyword = Keywords::clean($data['keyword'] ?? null);

        $settings = (array) $project->settings;
        $map = (array) ($settings['page_keywords'] ?? []);
        if ($keyword !== null && ! isset($map[$page->url_hash]) && count($map) >= (int) config('seo.onpage.max_page_keywords')) {
            return back()->withErrors(['keyword' => 'This project already has the maximum number of page keywords ('.config('seo.onpage.max_page_keywords').').'])->withInput();
        }

        $old = Keywords::clean($page->target_keyword);
        if ($old === $keyword) {
            return back()->with('success', 'Nothing changed.');
        }

        if ($keyword === null) {
            unset($map[$page->url_hash]);
        } else {
            $map[$page->url_hash] = $keyword;
        }
        if ($map === []) {
            unset($settings['page_keywords']);
        } else {
            $settings['page_keywords'] = $map;
        }
        $project->settings = $settings === [] ? null : $settings;
        $project->save();

        $page->forceFill(['target_keyword' => $keyword])->save();
        $runner->rescorePage($page);
        $this->audit->log('page.target_keyword_set', $project, ['keyword' => $old], ['keyword' => $keyword], ['url' => $page->url, 'crawl_id' => $crawl->id], subject: $page);

        return back()->with('success', $keyword === null ? 'The target keyword was removed.' : 'The target keyword was saved. Run the audit again to refresh the keyword issues.');
    }
}
