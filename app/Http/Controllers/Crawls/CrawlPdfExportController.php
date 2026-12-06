<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Project;
use App\Services\Crawler\PageFilter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** PDF export of a crawl: summary plus the crawled pages (capped, the CSV has everything). */
class CrawlPdfExportController extends Controller
{
    public const MAX_ROWS = 1000;

    public function __invoke(Request $request, Project $project, Crawl $crawl): Response
    {
        $this->authorize('view', $project);

        $filters = PageFilter::filters($request);
        [$sort, $direction] = PageFilter::sort($request);
        $base = PageFilter::apply($crawl->pages(), $filters);

        $pages = (clone $base)->select([
            'id', 'crawl_id', 'url', 'status_code', 'fetch_error', 'blocked_by_robots', 'depth', 'title', 'is_indexable',
            'response_time_ms', 'word_count', 'inbound_links', 'in_sitemap', 'is_orphan',
        ])->orderBy($sort, $direction)->orderBy('id')->limit(self::MAX_ROWS)->get();

        $filename = 'crawl-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-'.$crawl->id.'.pdf';

        return Pdf::loadView('crawls.pdf', [
            'project' => $project,
            'crawl' => $crawl->load('starter:id,name'),
            'pages' => $pages,
            'total' => (clone $base)->count(),
            'activeFilters' => array_filter($filters),
            'max' => self::MAX_ROWS,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->download($filename);
    }
}
