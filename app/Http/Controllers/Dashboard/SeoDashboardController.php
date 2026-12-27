<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportPeriodRules;
use App\Models\Project;
use App\Services\Dashboard\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * The SEO dashboard (guide M12.2, M12.3, M12.9). Every member can open it (`view`). It reads the stored summary (dashboard_summaries) and computes
 * directly only when that is missing or stale. The trend endpoint returns a server-aggregated series for a preset or a custom range.
 */
class SeoDashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('seo-dashboard.index', ['project' => $project, 'sd' => $this->payload($request, $project, $this->dashboard->summary($project))]);
    }

    public function data(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json($this->payload($request, $project, $this->dashboard->summary($project)));
    }

    /** Recomputes now (every member may ask; rate limited by the route). */
    public function refresh(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json($this->payload($request, $project, $this->dashboard->refresh($project)));
    }

    /** Chart series: ?range=7|28|90 (ending at the newest day with data) or ?from=Y-m-d&to=Y-m-d (custom, at most 366 days, not in the future). */
    public function trend(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        [$from, $to] = $this->range($request, $project);
        if ($from === null) {
            return response()->json(['from' => null, 'to' => null, 'current' => null, 'previous' => null, 'deltas' => null, 'daily' => [], 'message' => __('No Search Console or Analytics data has been imported yet.')]);
        }

        return response()->json($this->dashboard->trend($project, $from, $to));
    }

    /** @return array{0: ?string, 1: ?string} */
    public function range(Request $request, Project $project): array
    {
        if ($request->filled('from') || $request->filled('to')) {
            $v = Validator::make($request->only(['from', 'to']), ReportPeriodRules::rules('from', 'to'));
            $v->after(fn ($v) => ReportPeriodRules::check($v, 'from', 'to', true));
            $data = $v->validate();

            return [$data['from'], $data['to']];
        }
        $days = (int) (Validator::make($request->only('range'), ['range' => ['nullable', 'integer', 'in:7,28,90']])->validate()['range'] ?? 28);
        $through = $this->dashboard->dataThrough($project);
        if ($through === null) {
            return [null, null];
        }

        return [$through->subDays($days - 1)->toDateString(), $through->toDateString()];
    }

    /** @param array<string, mixed> $summary @return array<string, mixed> */
    private function payload(Request $request, Project $project, array $summary): array
    {
        return $summary + [
            'can_manage' => (bool) $request->user()?->can('manage', $project),
            'urls' => [
                'data' => route('seo-dashboard.data', $project), 'refresh' => route('seo-dashboard.refresh', $project),
                'trend' => route('seo-dashboard.trend', $project), 'export' => route('exports.dashboard', $project),
            ],
            'today' => CarbonImmutable::today()->toDateString(),
        ];
    }
}
