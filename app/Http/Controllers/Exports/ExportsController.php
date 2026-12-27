<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\SeoDashboardController;
use App\Models\Alert;
use App\Models\Opportunity;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Dashboard\DashboardService;
use App\Services\Exports\ExportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The Module 12 CSV exports through ExportService (guide M12.8): every member (`view`), rate limited (`exports`, 30 per minute per user). */
class ExportsController extends Controller
{
    public function __construct(private ExportService $exports, private AuditLogger $audit) {}

    /** The daily search and analytics metrics of the dashboard range (?range=7|28|90 or ?from&to). */
    public function dashboard(Request $request, Project $project, SeoDashboardController $controller, DashboardService $dashboard): StreamedResponse
    {
        $this->authorize('view', $project);
        [$from, $to] = $controller->range($request, $project);
        $rows = $from === null ? [] : $dashboard->daily($project, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
        $this->audit->logSafely('export.dashboard', $project, [], [], ['from' => $from, 'to' => $to, 'rows' => count($rows)], null, $request->user());

        return $this->exports->csv('dashboard-'.$project->domain.'-'.($from ?? 'no-data').'-to-'.($to ?? 'no-data'),
            ['Date' => 'text', 'Clicks' => 'number', 'Impressions' => 'number', 'CTR (%)' => 'number', 'Average position' => 'number', 'Organic users' => 'number', 'Sessions' => 'number'],
            array_map(fn ($r) => [$r['date'], $r['clicks'], $r['impressions'], $r['ctr'], $r['position'], $r['users'], $r['sessions']], $rows));
    }

    public function alerts(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('view', $project);
        $this->audit->logSafely('export.alerts', $project, [], [], [], null, $request->user());
        $rows = Alert::query()->where('project_id', $project->id)->orderByDesc('last_triggered_at')->orderByDesc('id')->limit(10000)->cursor()
            ->map(fn (Alert $a) => [$a->type->label(), $a->severity->label(), $a->title, $a->message, ucfirst($a->status), $a->first_triggered_at->toIso8601String(), $a->last_triggered_at->toIso8601String(), $a->occurrences]);

        return $this->exports->csv('alerts-'.$project->domain,
            ['Type' => 'text', 'Severity' => 'text', 'Title' => 'text', 'Message' => 'text', 'Status' => 'text', 'First triggered' => 'text', 'Last triggered' => 'text', 'Occurrences' => 'number'], $rows);
    }

    public function opportunities(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('view', $project);
        $this->audit->logSafely('export.opportunities', $project, [], [], [], null, $request->user());
        $rows = Opportunity::query()->where('project_id', $project->id)->where('status', 'open')->orderByDesc('score')->orderByDesc('gain')->orderBy('id')->limit(20000)->cursor()
            ->map(fn (Opportunity $o) => [$o->type, $o->query, (string) $o->url, $o->gain, $o->score, $o->priority, $o->evidence, (string) $o->action]);

        return $this->exports->csv('opportunities-'.$project->domain,
            ['Type' => 'text', 'Query' => 'text', 'URL' => 'text', 'Estimated extra clicks' => 'number', 'Score' => 'number', 'Priority' => 'text', 'Evidence' => 'text', 'Suggested action' => 'text'], $rows);
    }
}
