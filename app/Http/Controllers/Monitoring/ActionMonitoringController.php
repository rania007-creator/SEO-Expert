<?php

declare(strict_types=1);

namespace App\Http\Controllers\Monitoring;

use App\Enums\ActionStatus;
use App\Http\Controllers\Controller;
use App\Models\Action;
use App\Models\Project;
use App\Services\Actions\ActionExplorer;
use App\Services\Actions\ActionPageReader;
use App\Services\Google\SearchExplorer;
use App\Services\Monitoring\VerificationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Module 11 additions to the Action Center drawer: "Re-check now" (owner, SEO manager) and the before/after impact of a completed change
 * (every member; correlation, not proof).
 */
class ActionMonitoringController extends Controller
{
    public function __construct(private ActionExplorer $explorer) {}

    public function recheck(Request $request, Project $project, int $action, VerificationService $verification): JsonResponse
    {
        $this->authorize('approve', $project);
        $a = $this->find($project, $action);
        $check = $verification->recheckNow($a, $request->user());
        if ($check === null) {
            $message = __('Only a completed change that can be read on the page can be re-checked.');

            return response()->json(['message' => $message, 'errors' => ['action' => [$message]], 'ac' => $this->explorer->page($project, $request->user(), $request->query())], 422);
        }
        $message = match ($check->status) {
            'verified' => __('The live page shows the change.'),
            'mismatch' => __('The live page does not show the change.'),
            'unreachable' => __('The page could not be read. Try again later.'),
            default => __('Checked.'),
        };

        return response()->json(['message' => $message, 'check' => $check->status, 'ac' => $this->explorer->page($project, $request->user(), $request->query())]);
    }

    public function impact(Request $request, Project $project, int $action, SearchExplorer $search, ActionPageReader $pages): JsonResponse
    {
        $this->authorize('view', $project);
        $a = $this->find($project, $action);
        $url = $pages->url($a);
        if ($a->status !== ActionStatus::Completed || $a->completed_at === null || $url === null) {
            return response()->json(['ok' => false, 'message' => __('The impact is shown for completed changes of one page.')]);
        }
        $done = CarbonImmutable::parse($a->completed_at)->startOfDay();
        $today = CarbonImmutable::now()->startOfDay();
        $afterTo = $done->addDays(28)->min($today);
        $afterDays = max(0, (int) $done->diffInDays($afterTo));
        $before = $search->pageMetrics($project, $url, $done->subDays(28)->toDateString(), $done->subDay()->toDateString());
        $after = $afterDays < 1 ? null : $search->pageMetrics($project, $url, $done->addDay()->toDateString(), $afterTo->toDateString());
        $strip = fn (?array $m) => $m === null ? null : ['clicks' => $m['clicks'], 'impressions' => $m['impressions'], 'ctr' => round($m['ctr'] * 100, 2), 'position' => $m['position']];

        return response()->json(['ok' => true, 'page' => $url, 'before' => $strip($before), 'after' => $strip($after), 'after_days' => $afterDays,
            'note' => __('28 days before and up to 28 days after the change, from Search Console. Other things change too (season, Google updates, competitors): this is a correlation, not proof.')]);
    }

    private function find(Project $project, int $id): Action
    {
        return Action::query()->where('project_id', $project->id)->with('project')->findOrFail($id);
    }
}
