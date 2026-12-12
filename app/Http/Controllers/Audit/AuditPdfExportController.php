<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Enums\IssueSeverity;
use App\Http\Controllers\Controller;
use App\Models\Issue;
use App\Models\Project;
use App\Services\Audit\IssueFilter;
use App\Services\Audit\RuleRegistry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** PDF export of the issues of one crawl: severity summary plus the issues (capped; the CSV has everything). Honours the issue filters. */
class AuditPdfExportController extends Controller
{
    use ResolvesAuditCrawl;

    public const MAX_ROWS = 500;

    public function __invoke(Request $request, Project $project, RuleRegistry $registry): Response
    {
        $this->authorize('view', $project);

        $crawl = $this->auditCrawl($request, $project);
        abort_if($crawl === null, 404);

        $filters = IssueFilter::filters($request);
        $base = IssueFilter::apply(Issue::query()->where('crawl_id', $crawl->id)->where('project_id', $project->id), $filters);

        $bySeverity = (clone $base)->selectRaw('severity, COUNT(*) AS n')->groupBy('severity')->pluck('n', 'severity');
        $issues = (clone $base)->orderByRaw("FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')")->orderBy('rule_code')->orderBy('id')
            ->limit(self::MAX_ROWS)->get();

        $filename = 'issues-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-crawl-'.$crawl->id.'.pdf';

        return Pdf::loadView('audit.pdf', [
            'project' => $project, 'crawl' => $crawl, 'issues' => $issues, 'registry' => $registry,
            'bySeverity' => $bySeverity, 'severities' => IssueSeverity::cases(), 'total' => (int) $bySeverity->sum(),
            'activeFilters' => array_filter($filters), 'max' => self::MAX_ROWS, 'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->download($filename);
    }
}
