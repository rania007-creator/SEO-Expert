<?php

declare(strict_types=1);

namespace App\Http\Controllers\Execution;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Http\Controllers\Controller;
use App\Jobs\Execution\RollbackWebsiteChangeJob;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\Project;
use App\Models\WebsiteChangeLog;
use App\Services\Execution\RollbackService;
use App\Services\Execution\WebsiteConnections;
use App\Services\Execution\WebsiteExecutor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Module 10: what was (or will be) applied to the website. Approving and running stays in the Action Center (Module 9); this page adds the
 * read-only preview, the before/after log of every website change and the rollback.
 */
class WebsiteChangesController extends Controller
{
    private const LISTED = [ActionStatus::Approved, ActionStatus::Scheduled, ActionStatus::Executing, ActionStatus::Completed, ActionStatus::Failed];

    public function __construct(private WebsiteExecutor $executor, private WebsiteConnections $connections, private RollbackService $rollbacks) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);
        $actions = Action::query()->where('project_id', $project->id)->where('type', '!=', ActionType::ManualTask->value)
            ->whereIn('status', array_map(fn (ActionStatus $s) => $s->value, self::LISTED))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(25)->withQueryString();
        $latest = WebsiteChangeLog::query()->whereIn('action_id', $actions->pluck('id'))->orderByDesc('id')->get()->unique('action_id')->keyBy('action_id');

        return view('website.changes', [
            'project' => $project, 'actions' => $actions, 'latest' => $latest, 'integration' => $this->connections->find($project),
            'reasons' => $actions->getCollection()->mapWithKeys(fn (Action $a) => [$a->id => in_array($a->status, [ActionStatus::Approved, ActionStatus::Scheduled], true) ? $this->executor->unavailableReason($a->setRelation('project', $project)) : null]),
        ]);
    }

    public function show(Request $request, Project $project, int $action): View
    {
        $this->authorize('view', $project);

        return view('website.show', $this->detail($request, $project, $this->find($project, $action), null));
    }

    /** Read-only: reads the page through the website API and shows the exact change. Nothing is written. */
    public function preview(Request $request, Project $project, int $action): View
    {
        $this->authorize('edit', $project);
        $a = $this->find($project, $action);

        return view('website.show', $this->detail($request, $project, $a, $this->executor->preview($a)));
    }

    public function rollback(Request $request, Project $project, int $action): RedirectResponse
    {
        $this->authorize('approve', $project);
        $force = $request->boolean('force');
        if ($force) {
            $this->authorize('administer', $project);
        }
        $a = $this->find($project, $action);
        if ($this->rollbacks->rollbackable($a) === null) {
            return back()->with('error', __('This change cannot be rolled back: only a completed change that SEO Expert wrote itself can be rolled back, once.'));
        }
        RollbackWebsiteChangeJob::dispatch($a->id, $request->user()->id, $force);

        return redirect()->route('website.changes.show', [$project, $a->id])->with('success', __('The rollback was started. Its result appears in the log below.'));
    }

    /**
     * @param  array<string, mixed>|null  $preview
     * @return array<string, mixed>
     */
    private function detail(Request $request, Project $project, Action $action, ?array $preview): array
    {
        $user = $request->user();

        return [
            'project' => $project, 'action' => $action, 'preview' => $preview,
            'logs' => WebsiteChangeLog::query()->with('user:id,name')->where('action_id', $action->id)->orderByDesc('id')->limit(50)->get(),
            'runs' => ActionRun::query()->where('action_id', $action->id)->orderByDesc('id')->limit(20)->get(),
            'reason' => in_array($action->status, [ActionStatus::Approved, ActionStatus::Scheduled], true) ? $this->executor->unavailableReason($action) : null,
            'canPreview' => $user->can('edit', $project) && $action->status !== ActionStatus::Completed,
            'canRollback' => $user->can('approve', $project) && $this->rollbacks->rollbackable($action) !== null,
            'canForce' => $user->can('administer', $project),
        ];
    }

    /** Plain words for a change log status. */
    public static function statusText(string $status): string
    {
        return match ($status) {
            'written' => __('Written'), 'already' => __('Already on the website'), 'pending' => __('Previous value stored'), 'refused' => __('Not sent'),
            'unknown' => __('Outcome unknown'), 'ignored' => __('Ignored by the website'), default => __('Failed'),
        };
    }

    private function find(Project $project, int $id): Action
    {
        /** @var Action $action */
        $action = Action::query()->where('project_id', $project->id)->where('type', '!=', ActionType::ManualTask->value)->findOrFail($id);

        return $action->setRelation('project', $project);
    }
}
