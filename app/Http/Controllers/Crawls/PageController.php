<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Keyword;
use App\Models\Opportunity;
use App\Models\Page;
use App\Models\Project;
use App\Services\Audit\RuleRegistry;
use App\Services\Google\SearchExplorer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PageController extends Controller
{
    public function show(Project $project, Crawl $crawl, Page $page, RuleRegistry $registry, SearchExplorer $search): View
    {
        $this->authorize('view', $project);

        $inbound = DB::table('page_links as l')->join('pages as p', 'p.id', '=', 'l.from_page_id')
            ->where('l.to_page_id', $page->id)->where('l.is_internal', true)
            ->orderBy('p.url')->select('p.id as page_id', 'p.url', 'p.title', 'l.anchor_text', 'l.is_nofollow')
            ->paginate(25, pageName: 'inbound')->withQueryString();

        $outbound = $page->outboundLinks()->with('toPage:id,status_code,blocked_by_robots')
            ->orderByDesc('is_internal')->orderBy('id')->paginate(50, pageName: 'outbound')->withQueryString();

        // Module 5 (M5.9): Search Console figures of this URL for the newest 28 imported days; null when Google has no data for it.
        $bounds = $search->bounds($project);
        $searchMetrics = $bounds === null ? null : $search->pageMetrics($project, (string) $page->normalized_url, Carbon::parse($bounds['latest'])->subDays(27)->toDateString(), $bounds['latest']);

        // Module 6 (M6.9): the keywords that rank with this page and the opportunities found for it.
        $pageKeywords = Keyword::query()->where('project_id', $project->id)->where('best_url', (string) $page->normalized_url)->orderByDesc('current_clicks')->orderByDesc('current_impressions')->limit(10)->get(['id', 'keyword', 'current_position', 'current_clicks', 'current_impressions']);
        $pageOpportunities = Opportunity::query()->where('project_id', $project->id)->where('url', (string) $page->normalized_url)->where('status', 'open')->orderByDesc('score')->limit(10)->get(['id', 'type', 'query', 'score', 'priority', 'gain']);

        return view('crawls.page', [
            'pageKeywords' => $pageKeywords,
            'pageOpportunities' => $pageOpportunities,
            'searchMetrics' => $searchMetrics,
            'project' => $project,
            'crawl' => $crawl,
            'page' => $page,
            'inbound' => $inbound,
            'outbound' => $outbound,
            'images' => $page->images()->orderBy('id')->limit(200)->get(),
            'imagesTotal' => $page->images()->count(),
            'issues' => Issue::query()->where('crawl_id', $crawl->id)->where('page_id', $page->id)
                ->orderByRaw("FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')")->orderBy('id')->get(),
            'registry' => $registry,
        ]);
    }
}
