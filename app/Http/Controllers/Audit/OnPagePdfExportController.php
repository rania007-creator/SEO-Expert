<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\OnPage\OnPageFilter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** PDF export of the On-Page table (capped; the CSV has everything). Honours the filters and sort of the screen. */
class OnPagePdfExportController extends Controller
{
    use ResolvesAuditCrawl;

    public const MAX_ROWS = 500;

    public function __invoke(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        $crawl = $this->auditCrawl($request, $project);
        abort_if($crawl === null, 404);

        $filters = OnPageFilter::filters($request);
        [$sort, $direction] = OnPageFilter::sort($request);
        $base = OnPageFilter::apply(OnPageFilter::base($crawl->id), $filters);

        $pages = OnPageFilter::order(OnPageFilter::withIssueCount((clone $base)->select([
            'id', 'url', 'title', 'meta_description', 'h1_count', 'word_count', 'target_keyword', 'seo_score',
        ])), $sort, $direction)->limit(self::MAX_ROWS)->get();

        $filename = 'on-page-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-crawl-'.$crawl->id.'.pdf';

        return Pdf::loadView('audit.onpage.pdf', [
            'project' => $project, 'crawl' => $crawl, 'pages' => $pages, 'total' => (clone $base)->count(),
            'activeFilters' => array_filter($filters), 'max' => self::MAX_ROWS, 'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->download($filename);
    }
}
