<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Contracts\ExecutionContract;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\ActionComment;
use App\Models\ActionRun;
use App\Models\ActionStatusHistory;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use App\Models\VerificationCheck;
use App\Services\Execution\Contracts\KnowsConnection;
use Illuminate\Support\Collection;

/**
 * Builds the `$ac` array the Action Center screens read (shape in docs/MODULE9_FRONTEND.md). Read only; every query is scoped to the project.
 * Text from crawled pages and from the model is returned as plain text; the views escape it.
 */
class ActionExplorer
{
    public const BOARD_LIMIT = 12;

    public const AWAITING_LIMIT = 6;

    public const ACTIVITY_LIMIT = 30;

    public function __construct(private ExecutionContract $executor) {}

    /**
     * One page of the list plus what the other tabs need. Filtering, sorting and paging happen in SQL; the number of queries does not grow with the data.
     *
     * @param  array<string, mixed>  $input  raw query (q, status, risk, type, priority, assignee, days, sort, dir, page, per)
     * @return array<string, mixed>
     */
    public function page(Project $project, ?User $user, array $input = []): array
    {
        $f = ActionQuery::clean($input);
        $total = (clone ActionQuery::filtered($project->id, $f))->count();
        $last = max(1, (int) ceil($total / $f['per']));
        $f['page'] = min($f['page'], $last);   // a page past the end shows the last page; the answer says which page it is
        $pageRows = ActionQuery::sorted(ActionQuery::filtered($project->id, $f), $f)->forPage($f['page'], $f['per'])->get();
        $awaiting = Action::query()->where('project_id', $project->id)->where('status', 'pending_approval')
            ->orderByRaw('('.ActionQuery::rank('risk_level').' + '.ActionQuery::rank('priority').') desc')->orderByDesc('id')->limit(self::AWAITING_LIMIT)->get();
        $boardIds = Action::query()->fromSub(
            ActionQuery::filtered($project->id, $f, false)->select('id')->selectRaw('ROW_NUMBER() OVER (PARTITION BY status ORDER BY '.ActionQuery::rank('priority').' DESC, id DESC) AS rn'),
            't'
        )->where('rn', '<=', self::BOARD_LIMIT)->pluck('id');
        $board = Action::query()->whereIn('id', $boardIds)->get()->groupBy(fn (Action $a) => $a->status->value);
        $boardCounts = ActionQuery::filtered($project->id, $f, false)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $counts = Action::query()->where('project_id', $project->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $highWaiting = Action::query()->where('project_id', $project->id)->where('status', 'pending_approval')->where('risk_level', 'high')->count();
        $activity = ActionStatusHistory::query()->join('actions', 'actions.id', '=', 'action_status_history.action_id')->where('actions.project_id', $project->id)
            ->where('action_status_history.to_status', '!=', 'detected')->orderByDesc('action_status_history.id')->limit(self::ACTIVITY_LIMIT)
            ->get(['action_status_history.action_id', 'action_status_history.to_status', 'action_status_history.user_id', 'action_status_history.note', 'action_status_history.created_at', 'actions.title']);

        // Everything the rows need, loaded once for every row that will be sent (page + overview + board).
        $all = $pageRows->concat($awaiting)->concat($board->flatten())->unique('id');
        $ids = $all->pluck('id');
        $history = ActionStatusHistory::query()->whereIn('action_id', $ids)->orderBy('id')->get()->groupBy('action_id');
        $comments = ActionComment::query()->whereIn('action_id', $ids)->orderBy('id')->get()->groupBy('action_id');
        $runs = ActionRun::query()->whereIn('action_id', $ids)->orderByDesc('id')->get()->groupBy('action_id');
        $checks = VerificationCheck::query()->whereIn('action_id', $ids)->orderByDesc('id')->get()->groupBy('action_id');
        $recs = Recommendation::query()->whereIn('id', $all->pluck('recommendation_id')->filter())->pluck('title', 'id');
        $members = $project->members()->orderBy('users.name')->get(['users.id', 'users.name']);
        $roles = $project->memberships()->pluck('role', 'user_id');
        $names = User::query()->whereIn('id', $history->flatten()->pluck('user_id')->merge($comments->flatten()->pluck('user_id'))->merge($activity->pluck('user_id'))->merge($all->pluck('approved_by'))->filter()->unique())->pluck('name', 'id');
        $can = fn (string $a) => $user?->can($a, $project) ?? false;
        $row = fn (Action $a) => $this->row($a, $history->get($a->id, collect()), $comments->get($a->id, collect()), $runs->get($a->id, collect()), $names, $recs, $checks->get($a->id, collect()));
        $from = $total === 0 ? 0 : ($f['page'] - 1) * $f['per'] + 1;

        return [
            'meta' => [
                'approval_required' => true, 'max_schedule_days' => (int) config('seo.actions.max_schedule_days', 90), 'max_attempts' => (int) config('seo.actions.max_attempts', 3),
                'integration' => $this->executor instanceof KnowsConnection ? $this->executor->connectedFor($project) : ! ($this->executor instanceof PendingIntegrationExecutor), 'can_edit' => $can('edit'), 'can_decide' => $can('approve'),
                'total' => (int) $counts->sum(), 'counts' => $counts->all(), 'board_counts' => $boardCounts->all(), 'high_risk_waiting' => $highWaiting,
                'pagination' => ['page' => $f['page'], 'per_page' => $f['per'], 'total' => $total, 'last_page' => $last, 'from' => $from, 'to' => $total === 0 ? 0 : min($total, $f['page'] * $f['per']), 'per_page_options' => ActionQuery::PER_PAGE],
                'query' => $f, 'board_limit' => self::BOARD_LIMIT, 'user_id' => $user?->id, 'user_name' => (string) $user?->name,
                'confirm_phrase' => ApprovalService::CONFIRM_PHRASE,
            ],
            'project' => ['domain' => $project->domain],
            'statuses' => ['recommended' => 'Recommended', 'pending_approval' => 'Pending approval', 'approved' => 'Approved', 'scheduled' => 'Scheduled', 'executing' => 'Executing', 'completed' => 'Completed', 'failed' => 'Failed', 'rejected' => 'Rejected'],
            'risks' => ['low' => 'Low risk', 'medium' => 'Medium risk', 'high' => 'High risk'],
            'priorities' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
            'types' => collect(ActionType::cases())->mapWithKeys(fn (ActionType $t) => [$t->value => ['label' => $t->label(), 'risk' => (string) (config('seo.actions.risk')[$t->value] ?? 'high')]])->all(),
            'members' => $members->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'role' => (string) ($roles[$m->id] instanceof \BackedEnum ? $roles[$m->id]->value : ($roles[$m->id] ?? 'viewer'))])->values()->all(),
            'actions' => $pageRows->map($row)->values()->all(),
            'awaiting' => $awaiting->map($row)->values()->all(),
            'board' => $board->map(fn ($g) => $g->sort(fn (Action $x, Action $y) => [self::weight($y->priority), $y->id] <=> [self::weight($x->priority), $x->id])->map($row)->values()->all())->all(),
            'activity' => $activity->map(fn ($h) => ['id' => $h->action_id, 'title' => $h->title, 'status' => $h->to_status, 'by' => $h->user_id ? ($names[$h->user_id] ?? __('Former member')) : __('System'), 'at' => $h->created_at->toIso8601ZuluString(), 'note' => $h->note])->values()->all(),
            'audit_events' => ['action.created', 'action.submitted', 'action.approved', 'action.rejected', 'action.edited', 'action.scheduled', 'action.unscheduled', 'action.assigned', 'action.commented',
                'action.completed_manually', 'action.high_risk_confirmed', 'action.execution_started', 'action.completed', 'action.failed', 'action.verified', 'action.reopened', 'action.retried',
                'action.rolled_back', 'action.rollback_failed', 'action.verification_failed', 'action.verification_inconclusive', 'action.reverted', 'action.recheck_requested'],
        ];
    }

    /**
     * @param  Collection<int, ActionStatusHistory>  $history
     * @param  Collection<int, ActionComment>  $comments
     * @param  Collection<int, ActionRun>  $runs
     * @param  Collection<int|string, string>  $names
     * @param  Collection<int|string, string>  $recs
     * @param  Collection<int, VerificationCheck>|null  $checks
     * @return array<string, mixed>
     */
    private function row(Action $a, Collection $history, Collection $comments, Collection $runs, Collection $names, Collection $recs, ?Collection $checks = null): array
    {
        $checks ??= collect();
        $iso = fn ($d) => $d?->toIso8601ZuluString();
        $path = $a->target_ref ? (preg_match('~^https?://~i', $a->target_ref) ? (parse_url($a->target_ref, PHP_URL_PATH) ?: '/') : $a->target_ref) : '(site-wide)';

        return [
            'id' => $a->id, 'title' => $a->title, 'type' => $a->type->value, 'status' => $a->status->value, 'priority' => $a->priority, 'risk' => $a->risk_level, 'page' => $path,
            'element' => (string) $a->element, 'assignee' => $a->assigned_to, 'ai' => $a->is_ai && $a->edited_value === null, 'manual' => $a->isManual(),
            'current' => (string) $a->current_value, 'current_known' => $a->current_known, 'value_source' => $a->value_source, 'value_note' => $a->value_note, 'proposed' => (string) $a->effectiveValue(), 'original_proposed' => (string) $a->proposed_value, 'reason' => (string) $a->reason, 'evidence' => $a->evidence ?? [],
            'recommendation' => $a->recommendation_id ? ('Recommendation #'.$a->recommendation_id.(isset($recs[$a->recommendation_id]) ? ': '.$recs[$a->recommendation_id] : '')) : __('Created by hand'),
            'recommendation_id' => $a->recommendation_id, 'created' => $iso($a->created_at), 'scheduled_at' => $iso($a->scheduled_for), 'error' => $a->last_error, 'attempts' => $a->attempts,
            'max_attempts' => (int) config('seo.actions.max_attempts', 3), 'edited' => $a->edited_value !== null, 'high_risk_confirmed_at' => $iso($a->confirmed_high_risk_at),
            'reject_reason' => $a->rejected_reason, 'execution_message' => $a->execution_message, 'approved_at' => $iso($a->approved_at), 'approved_by' => $a->approved_by ? ($names[$a->approved_by] ?? null) : null,
            'verification' => $a->verification_status ? ['status' => $a->verification_status, 'note' => (string) $a->verification_note, 'at' => $iso($a->verified_at)] : null,
            'runs' => $runs->take(5)->map(fn (ActionRun $r) => ['kind' => $r->kind, 'status' => $r->status, 'message' => $r->message, 'error' => $r->error, 'verification' => $r->verification, 'at' => $iso($r->started_at)])->values()->all(),
            // Module 11: whether the change was rolled back (Module 10 sets actions.rolled_back_at), the live-page checks of the change (planned and done)
            // and whether a person can ask for one now.
            'rolled_back_at' => $iso($a->rolled_back_at),
            'checks' => $checks->take(8)->map(fn (VerificationCheck $c) => ['kind' => $c->kind, 'status' => $c->status, 'at' => $iso($c->checked_at ?? $c->scheduled_for),
                'planned' => $c->status === 'pending', 'note' => (string) ($c->result['note'] ?? '')])->values()->all(),
            'can_recheck' => $a->status === ActionStatus::Completed && $a->rolled_back_at === null && ! in_array($a->type, [ActionType::UrlSlugChange, ActionType::ContentUpdate, ActionType::ManualTask], true)
                && $runs->contains(fn (ActionRun $r) => $r->kind === 'execute' && $r->status === 'success'),
            'history' => $history->map(fn (ActionStatusHistory $h) => ['status' => $h->to_status, 'by' => $h->user_id ? ($names[$h->user_id] ?? __('Former member')) : __('System'), 'at' => $iso($h->created_at), 'note' => $h->note])->values()->all(),
            'comments' => $comments->map(fn (ActionComment $c) => ['by' => $c->user_id ? ($names[$c->user_id] ?? __('Former member')) : __('System'), 'at' => $iso($c->created_at), 'text' => $c->body])->values()->all(),
        ];
    }

    private static function weight(string $p): int
    {
        return ['high' => 3, 'medium' => 2, 'low' => 1][$p] ?? 0;
    }

    /** One action in the same shape as a list row (drawer opened from the activity feed or a link). Scoped to the project by the caller. */
    public function one(Action $a): array
    {
        $history = ActionStatusHistory::query()->where('action_id', $a->id)->orderBy('id')->get();
        $comments = ActionComment::query()->where('action_id', $a->id)->orderBy('id')->get();
        $runs = ActionRun::query()->where('action_id', $a->id)->orderByDesc('id')->get();
        $names = User::query()->whereIn('id', $history->pluck('user_id')->merge($comments->pluck('user_id'))->push($a->approved_by)->filter()->unique())->pluck('name', 'id');
        $recs = Recommendation::query()->whereIn('id', array_filter([$a->recommendation_id]))->pluck('title', 'id');
        $checks = VerificationCheck::query()->where('action_id', $a->id)->orderByDesc('id')->get();

        return $this->row($a, $history, $comments, $runs, $names, $recs, $checks);
    }
}
