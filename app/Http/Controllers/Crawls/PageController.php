<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PageController extends Controller
{
    public function show(Project $project, Crawl $crawl, Page $page): View
    {
        $this->authorize('view', $project);

        $inbound = DB::table('page_links as l')->join('pages as p', 'p.id', '=', 'l.from_page_id')
            ->where('l.to_page_id', $page->id)->where('l.is_internal', true)
            ->orderBy('p.url')->select('p.id as page_id', 'p.url', 'p.title', 'l.anchor_text', 'l.is_nofollow')
            ->paginate(25, pageName: 'inbound');

        $outbound = $page->outboundLinks()->with('toPage:id,status_code,blocked_by_robots')
            ->orderByDesc('is_internal')->orderBy('id')->paginate(50, pageName: 'outbound');

        return view('crawls.page', [
            'project' => $project,
            'crawl' => $crawl,
            'page' => $page,
            'inbound' => $inbound,
            'outbound' => $outbound,
            'images' => $page->images()->orderBy('id')->limit(200)->get(),
            'imagesTotal' => $page->images()->count(),
        ]);
    }
}
