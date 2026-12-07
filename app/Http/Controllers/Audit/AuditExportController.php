<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Issue;
use App\Models\Project;
use App\Services\Audit\IssueFilter;
use App\Services\Audit\RuleRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV / JSON export of the issues of one crawl (FR-45). Honours the filters of the issue list; only this project's rows. */
class AuditExportController extends Controller
{
    use ResolvesAuditCrawl;

    public const COLUMNS = ['Rule', 'Issue', 'Group', 'Severity', 'Status', 'URL', 'Found', 'Expected', 'Details', 'First Seen', 'Regression', 'Ignore Reason'];

    public function __invoke(Request $request, Project $project, RuleRegistry $registry): StreamedResponse
    {
        $this->authorize('view', $project);

        $crawl = $this->auditCrawl($request, $project);
        abort_if($crawl === null, 404);

        $format = $request->query('format') === 'json' ? 'json' : 'csv';
        $filters = IssueFilter::filters($request);
        $query = IssueFilter::apply(Issue::query()->where('crawl_id', $crawl->id)->where('project_id', $project->id), $filters)
            ->orderByRaw("FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')")->orderBy('rule_code')->orderBy('id');
        $filename = 'issues-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-crawl-'.$crawl->id.'.'.$format;

        $title = fn (string $code) => $registry->has($code) ? $registry->get($code)->title() : $code;

        if ($format === 'json') {
            return response()->streamDownload(function () use ($query, $title, $crawl, $project) {
                echo '{"project":'.json_encode($project->domain).',"crawl_id":'.$crawl->id.',"issues":[';
                $first = true;
                foreach ($query->cursor() as $issue) {
                    echo ($first ? '' : ',').json_encode([
                        'rule' => $issue->rule_code, 'title' => $title($issue->rule_code), 'group' => $issue->group->value,
                        'severity' => $issue->severity->value, 'status' => $issue->status->value, 'regression' => $issue->is_regression,
                        'first_seen_at' => $issue->first_seen_at?->toIso8601String(), 'ignore_reason' => $issue->ignore_reason, 'evidence' => $issue->evidence,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                    $first = false;
                }
                echo ']}';
            }, $filename, ['Content-Type' => 'application/json; charset=UTF-8']);
        }

        return response()->streamDownload(function () use ($query, $title) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel reads non-ASCII text correctly
            fputcsv($out, self::COLUMNS, ',', '"', '', "\r\n");
            foreach ($query->cursor() as $issue) {
                $e = (array) $issue->evidence;
                fputcsv($out, array_map($this->cell(...), [
                    $issue->rule_code, $title($issue->rule_code), $issue->group->label(), $issue->severity->label(), $issue->status->label(),
                    $e['url'] ?? '', is_scalar($e['current'] ?? null) ? $e['current'] : '', is_scalar($e['expected'] ?? null) ? $e['expected'] : '',
                    $e['details'] ?? '', $issue->first_seen_at?->format('Y-m-d H:i') ?? '', $issue->is_regression ? 'Yes' : 'No', $issue->ignore_reason ?? '',
                ]), ',', '"', '', "\r\n");
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evidence is text from the crawled site: one line per cell and no spreadsheet formulas. */
    private function cell(mixed $value): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
