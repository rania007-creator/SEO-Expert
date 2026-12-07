<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Page;
use App\Models\Project;
use App\Services\Audit\RuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PageController extends Controller
{
    public function show(Project $project, Crawl $crawl, Page $page, RuleRegistry $registry): View
    {
        $this->authorize('view', $project);

        $inbound = DB::table('page_links as l')->join('pages as p', 'p.id', '=', 'l.from_page_id')
            ->where('l.to_page_id', $page->id)->where('l.is_internal', true)
            ->orderBy('p.url')->select('p.id as page_id', 'p.url', 'p.title', 'l.anchor_text', 'l.is_nofollow')
            ->paginate(25, pageName: 'inbound')->withQueryString();

        $outbound = $page->outboundLinks()->with('toPage:id,status_code,blocked_by_robots')
            ->orderByDesc('is_internal')->orderBy('id')->paginate(50, pageName: 'outbound')->withQueryString();

        return view('crawls.page', [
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
