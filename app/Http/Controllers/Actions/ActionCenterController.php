<?php

declare(strict_types=1);

namespace App\Http\Controllers\Actions;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Http\Controllers\Controller;
use App\Models\Action;
use App\Models\InternalLinkSuggestion;
use App\Models\Project;
use App\Models\Recommendation;
use App\Services\Actions\ActionExplorer;
use App\Services\Actions\ActionFactory;
use App\Services\Actions\ActionQuery;
use App\Services\Actions\ApprovalService;
use App\Services\Actions\InvalidTransition;
use App\Support\Csv;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 9: the SEO Action Center. Read: every member. Edit, assign, comment, submit, complete by hand: editor and above (policy `edit`).
 * Approve, reject, schedule, reopen, retry, import recommendations: owner and SEO manager (policy `approve`). The workflow class enforces the same
 * rules again on the locked row, so a stale page or a forged request cannot skip a step. Rows are looked up inside the project (another project's
 * id is a 404). Mutations answer with the full fresh page data.
 */
class ActionCenterController extends Controller
{
    public function __construct(private ActionExplorer $explorer, private ApprovalService $approvals, private ActionFactory $factory) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('actions.index', ['project' => $project, 'ac' => $this->explorer->page($project, $request->user(), $request->query())]);
    }

    public function data(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json($this->explorer->page($project, $request->user(), $request->query()));
    }

    /** One action (for the drawer when it is not on the loaded page, e.g. opened from the activity feed). */
    public function show(Request $request, Project $project, int $action): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json(['action' => $this->explorer->one($this->find($project, $action))]);
    }

    /** Creates the missing actions of the project's open recommendations. */
    public function sync(Request $request, Project $project): JsonResponse
    {
        $this->authorize('approve', $project);
        $n = $this->factory->syncProject($project, $request->user());

        return $this->reply($project, $request, __(':n new action(s) created from recommendations.', ['n' => $n]), extra: ['created' => $n]);
    }

    public function fromRecommendation(Request $request, Project $project, int $recommendation): JsonResponse
    {
        $this->authorize('approve', $project);
        $rec = Recommendation::query()->where('project_id', $project->id)->findOrFail($recommendation);

        return $this->run($project, $request, function () use ($rec, $request, $project) {
            if ($rec->status === 'dismissed') {
                throw new InvalidTransition(__('A dismissed recommendation cannot be sent. Reopen it first.'), 422);
            }
            $existed = Action::query()->where('project_id', $project->id)->where('recommendation_id', $rec->id)->exists();
            $action = $this->factory->fromRecommendation($rec, $request->user());

            return [$existed ? __('This recommendation is already in the Action Center.') : __('Sent to the Action Center.'), ['action_id' => $action?->id, 'created' => ! $existed]];
        });
    }

    public function fromLink(Request $request, Project $project, int $link): JsonResponse
    {
        $this->authorize('approve', $project);
        $row = InternalLinkSuggestion::query()->where('project_id', $project->id)->findOrFail($link);

        return $this->run($project, $request, function () use ($row, $request) {
            $a = $this->factory->fromLinkSuggestion($row, $request->user());

            return [__('Sent to the Action Center.'), ['action_id' => $a->id]];
        });
    }

    public function submit(Request $request, Project $project, int $action): JsonResponse
    {
        return $this->decide($request, $project, $action, 'edit', fn (Action $a) => [$this->approvals->submit($a, $request->user()), __('Sent for approval.')]);
    }

    /** Step one of a high-risk approval: issues the one-time token and the warnings. */
    public function confirmation(Request $request, Project $project, int $action): JsonResponse
    {
        $this->authorize('approve', $project);
        $a = $this->find($project, $action);
        try {
            return response()->json($this->approvals->requestConfirmation($a, $request->user()));
        } catch (InvalidTransition $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }
    }

    public function approve(Request $request, Project $project, int $action): JsonResponse
    {
        $data = $request->validate(['confirmation_token' => ['nullable', 'string', 'max:100'], 'phrase' => ['nullable', 'string', 'max:20'], 'comment' => ['nullable', 'string', 'max:1000']]);

        return $this->decide($request, $project, $action, 'approve', function (Action $a) use ($request, $data) {
            $done = $this->approvals->approve($a, $request->user(), $data['confirmation_token'] ?? null, $data['phrase'] ?? null, $data['comment'] ?? null);

            return [$done, $done->status === ActionStatus::Approved && $done->execution_message ? __('Approved. :m', ['m' => $done->execution_message]) : __('Approved.')];
        });
    }

    public function bulkApprove(Request $request, Project $project): JsonResponse
    {
        $this->authorize('approve', $project);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer']]);
        $r = $this->approvals->bulkApprove($project, $data['ids'], $request->user());
        $msg = count($r['approved']).' '.__('low-risk action(s) approved.').($r['skipped'] ? ' '.count($r['skipped']).' '.__('skipped.') : '');

        return $this->reply($project, $request, $msg, extra: $r);
    }

    public function reject(Request $request, Project $project, int $action): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], ['reason.required' => __('Give a reason of at least 5 characters.'), 'reason.min' => __('Give a reason of at least 5 characters.')]);

        return $this->decide($request, $project, $action, 'approve', fn (Action $a) => [$this->approvals->reject($a, $request->user(), $data['reason']), __('Rejected.')]);
    }

    public function edit(Request $request, Project $project, int $action): JsonResponse
    {
        $data = $request->validate(['value' => ['present', 'nullable', 'string', 'max:5000']]);

        return $this->decide($request, $project, $action, 'edit', function (Action $a) use ($request, $data) {
            $reset = in_array($a->status, [ActionStatus::Approved, ActionStatus::Scheduled], true);

            return [$this->approvals->edit($a, $request->user(), (string) ($data['value'] ?? '')), $reset ? __('Edited. The earlier approval was cancelled.') : __('Proposed value updated.')];
        });
    }

    public function schedule(Request $request, Project $project, int $action): JsonResponse
    {
        $data = $request->validate(['when' => ['required', 'string', 'max:40']], ['when.required' => __('Pick a date and time.')]);

        return $this->decide($request, $project, $action, 'approve', fn (Action $a) => [$this->approvals->schedule($a, $request->user(), $data['when']), __('Scheduled.')]);
    }

    public function unschedule(Request $request, Project $project, int $action): JsonResponse
    {
        return $this->decide($request, $project, $action, 'approve', fn (Action $a) => [$this->approvals->unschedule($a, $request->user()), __('Schedule removed. The action is approved again.')]);
    }

    public function assign(Request $request, Project $project, int $action): JsonResponse
    {
        $data = $request->validate(['user_id' => ['present', 'nullable', 'integer']]);

        return $this->decide($request, $project, $action, 'edit', function (Action $a) use ($request, $data) {
            $done = $this->approvals->assign($a, $request->user(), $data['user_id'] ?? null);

            return [$done, $done->assigned_to ? __('Assigned.') : __('Assignee removed.')];
        });
    }

    public function comment(Request $request, Project $project, int $action): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']], ['body.required' => __('Write a comment first.')]);

        return $this->decide($request, $project, $action, 'edit', function (Action $a) use ($request, $data) {
            $this->approvals->comment($a, $request->user(), $data['body']);

            return [$a, __('Comment added.')];
        });
    }

    public function complete(Request $request, Project $project, int $action): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']], ['note.required' => __('Add a short note about what was done.'), 'note.min' => __('Add a short note about what was done.')]);

        return $this->decide($request, $project, $action, 'edit', fn (Action $a) => [$this->approvals->completeManually($a, $request->user(), $data['note']), __('Marked as completed.')]);
    }

    public function reopen(Request $request, Project $project, int $action): JsonResponse
    {
        return $this->decide($request, $project, $action, 'approve', fn (Action $a) => [$this->approvals->reopen($a, $request->user()), __('Reopened for a new decision.')]);
    }

    public function retry(Request $request, Project $project, int $action): JsonResponse
    {
        return $this->decide($request, $project, $action, 'approve', function (Action $a) use ($request) {
            $done = $this->approvals->retry($a, $request->user());

            return [$done, $done->execution_message ? __('Retry requested. :m', ['m' => $done->execution_message]) : __('Retry requested.')];
        });
    }

    /** CSV of the actions with the same filters the table uses. */
    public function export(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('view', $project);
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:200'], 'status' => ['nullable', Rule::in(ActionStatus::values())], 'risk' => ['nullable', 'in:low,medium,high'], 'type' => ['nullable', Rule::in(ActionType::values())],
            'priority' => ['nullable', 'in:high,medium,low'], 'assignee' => ['nullable', 'string', 'max:12'], 'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);
        $q = ActionQuery::filtered($project->id, ActionQuery::clean($f))->orderByDesc('id');
        $names = $project->members()->pluck('users.name', 'users.id');

        return response()->streamDownload(function () use ($q, $names) {
            $out = fopen('php://output', 'w');
            Csv::bom($out);
            Csv::row($out, ['Title', 'Type', 'Status', 'Risk', 'Priority', 'Page', 'Element', 'Assignee', 'Current value', 'Proposed value', 'Reason', 'Attempts', 'Verification', 'Scheduled for (UTC)', 'Created (UTC)']);
            $q->lazyById(200)->each(function (Action $a) use ($out, $names) {
                Csv::row($out, [Csv::cell($a->title), Csv::cell($a->type->label()), Csv::cell($a->status->label()), Csv::cell($a->risk_level), Csv::cell($a->priority), Csv::cell($a->target_ref), Csv::cell($a->element),
                    Csv::cell($a->assigned_to ? ($names[$a->assigned_to] ?? '') : ''), Csv::cell($a->current_value), Csv::cell($a->effectiveValue()), Csv::cell($a->reason), Csv::cell((string) $a->attempts, 'number'),
                    Csv::cell($a->verification_status), Csv::cell($a->scheduled_for?->format('Y-m-d H:i')), Csv::cell($a->created_at?->format('Y-m-d H:i'))]);
            });
            fclose($out);
        }, 'actions-'.now('UTC')->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function find(Project $project, int $id): Action
    {
        return Action::query()->where('project_id', $project->id)->with('project')->findOrFail($id);
    }

    /** @param Closure(Action): array{0: Action, 1: string} $do */
    private function decide(Request $request, Project $project, int $id, string $ability, Closure $do): JsonResponse
    {
        $this->authorize($ability, $project);
        $a = $this->find($project, $id);

        return $this->run($project, $request, function () use ($do, $a) {
            [$done, $message] = $do($a);

            return [$message, ['action_id' => $done->id]];
        });
    }

    /** @param Closure(): array{0: string, 1: array<string, mixed>} $do */
    private function run(Project $project, Request $request, Closure $do): JsonResponse
    {
        try {
            [$message, $extra] = $do();
        } catch (InvalidTransition $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['action' => [$e->getMessage()]], 'ac' => $this->explorer->page($project, $request->user(), $request->query())], $e->httpStatus);
        }

        return $this->reply($project, $request, $message, extra: $extra);
    }

    /** @param array<string, mixed> $extra */
    private function reply(Project $project, Request $request, string $message, array $extra = []): JsonResponse
    {
        return response()->json(['message' => $message] + $extra + ['ac' => $this->explorer->page($project, $request->user(), $request->query())]);
    }
}
