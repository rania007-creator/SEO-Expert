<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Google\AnalyticsExplorer;
use App\Services\Google\GoogleIntegrationService;
use App\Services\Google\GooglePageData;
use App\Services\Google\SearchExplorer;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 5: the Google Data page and its read-only JSON/CSV endpoints (M5.8). Every member of the project may read;
 * the figures are aggregated on the server for one project and one date range.
 */
class GoogleController extends Controller
{
    private const MAX_RANGE_DAYS = 500;

    public function __construct(private GooglePageData $page, private SearchExplorer $search, private AnalyticsExplorer $analytics, private GoogleIntegrationService $integrations) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('integrations.google.index', ['project' => $project, 'google' => $this->page->build($project, $request->user())]);
    }

    /** Totals, daily series and (optionally) the previous period for the KPI cards and the chart. */
    public function data(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        [$from, $to, $compare] = $this->range($request);
        $source = $request->query('source') === 'analytics' ? 'analytics' : 'search';

        $explorer = $source === 'analytics' ? $this->analytics : $this->search;
        $current = $explorer->summary($project, $from, $to);
        $payload = ['from' => $from, 'to' => $to, 'current' => $current, 'previous' => null];

        if ($compare) {
            $prev = SearchExplorer::previousRange($from, $to);
            $bounds = $this->search->bounds($project);
            // Only compare when the earlier period is covered by imported data.
            if ($bounds !== null && $prev['from'] >= $bounds['first']) {
                $payload['previous'] = ['from' => $prev['from'], 'to' => $prev['to']] + $explorer->summary($project, $prev['from'], $prev['to']);
            }
        }
        if ($source === 'analytics') {
            $payload['tables'] = [
                'landing_pages' => $this->analytics->tables($project, 'landing_pages', $from, $to)['rows'],
                'sources' => $this->analytics->tables($project, 'sources', $from, $to)['rows'],
                'channels' => $this->analytics->tables($project, 'landing_pages', $from, $to)['channels'],
            ];
        }

        return response()->json($payload);
    }

    /** One page of a Search Console report (queries, pages, countries, devices, search appearance). */
    public function rows(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        [$from, $to, $compare] = $this->range($request);
        $v = Validator::make($request->query(), [
            'dim' => ['required', 'in:'.implode(',', SearchExplorer::DIMENSIONS)],
            'q' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'in:label,clicks,impressions,ctr,position'],
            'dir' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        abort_if($v->fails(), 422, (string) $v->errors()->first());

        return response()->json($this->search->rows($project, (string) $request->query('dim'), $from, $to, (string) $request->query('q', ''), (string) $request->query('sort', 'clicks'), (string) $request->query('dir', 'desc'), (int) $request->query('page', 1), (int) $request->query('per', 8), $compare));
    }

    /** Sync progress for the page's polling. */
    public function status(Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        $integration = $this->integrations->find($project);
        $run = $integration?->syncRuns()->latest('id')->first();

        return response()->json($this->page->progress($run) + ['status' => $run?->status, 'rows' => $run->rows_imported ?? 0]);
    }

    public function export(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('view', $project);
        [$from, $to, $compare] = $this->range($request);
        $dim = (string) $request->query('dim', 'queries');
        abort_unless(in_array($dim, SearchExplorer::DIMENSIONS, true), 422);
        $q = (string) $request->query('q', '');
        $sort = in_array($request->query('sort'), ['label', 'clicks', 'impressions', 'ctr', 'position'], true) ? (string) $request->query('sort') : 'clicks';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $label = ['queries' => 'Query', 'pages' => 'Page', 'countries' => 'Country', 'devices' => 'Device', 'appearance' => 'Search appearance'][$dim];

        return response()->streamDownload(function () use ($project, $dim, $from, $to, $q, $sort, $dir, $label) {
            $out = fopen('php://output', 'w');
            Csv::bom($out);
            Csv::row($out, [$label, 'Clicks', 'Impressions', 'CTR', 'Position']);
            $written = 0;
            for ($page = 1; $page <= 20; $page++) {
                $chunk = $this->search->rows($project, $dim, $from, $to, mb_substr($q, 0, 200), $sort, $dir, $page, 500, false, 500);
                foreach ($chunk['rows'] as $r) {
                    Csv::row($out, [Csv::cell($r['label']), Csv::cell($r['clicks'], 'number'), Csv::cell($r['impressions'], 'number'), Csv::cell(number_format($r['ctr'] * 100, 2, '.', '').'%', 'number'), Csv::cell(number_format($r['position'], 1, '.', ''), 'number')]);
                    $written++;
                }
                if ($page >= $chunk['pages']) {
                    break;
                }
            }
            fclose($out);
        }, "search-console-{$dim}-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** @return array{0: string, 1: string, 2: bool} */
    private function range(Request $request): array
    {
        $v = Validator::make($request->query(), [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        abort_if($v->fails(), 422, (string) $v->errors()->first());
        $from = (string) $request->query('from');
        $to = (string) $request->query('to');
        abort_if(CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > self::MAX_RANGE_DAYS, 422, 'The date range is too long.');

        return [$from, $to, filter_var($request->query('compare', '1'), FILTER_VALIDATE_BOOLEAN)];
    }
}
