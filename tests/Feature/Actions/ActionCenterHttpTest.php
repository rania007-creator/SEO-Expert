<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Enums\ActionStatus as S;
use App\Enums\Role;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Models\ActionComment;
use App\Models\ActionStatusHistory;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use App\Notifications\ActionNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 9 over HTTP: page, data, every decision, roles, isolation, validation, audit. */
class ActionCenterHttpTest extends TestCase
{
    use BuildsActions, CreatesProjects, RefreshDatabase;

    /** Every Module 9 project route besides the page itself (the authorization matrix test requires each one to be covered). */
    public const ROUTE_NAMES = ['actions.data', 'actions.show', 'actions.export', 'actions.sync', 'actions.bulk-approve', 'actions.from-recommendation', 'actions.from-link', 'actions.submit', 'actions.confirmation',
        'actions.approve', 'actions.reject', 'actions.edit', 'actions.schedule', 'actions.unschedule', 'actions.assign', 'actions.comment', 'actions.complete', 'actions.reopen', 'actions.retry'];

    private function url(Project $p, string $path = ''): string
    {
        return "/projects/{$p->id}/actions{$path}";
    }

    public function test_member_sees_real_actions_and_no_sample_notice(): void
    {
        $project = $this->createProject();
        $this->makeAction($project, S::PendingApproval, ['title' => 'Shorten the trail shoes title']);
        $viewer = $this->userWithRole($project, Role::Viewer);

        $res = $this->actingAs($viewer)->get($this->url($project))->assertOk();
        $res->assertSee('Shorten the trail shoes title')->assertSee('actionCenter', false)->assertDontSee('Static preview');
        $this->assertFalse($this->actingAs($viewer)->getJson($this->url($project, '/data'))->json('meta.can_edit'));
    }

    public function test_data_endpoint_has_the_documented_shape(): void
    {
        $project = $this->createProject();
        $this->makeAction($project, S::Approved);
        $json = $this->actingAs($project->owner)->getJson($this->url($project, '/data'))->assertOk()->json();

        foreach (['meta', 'project', 'statuses', 'risks', 'priorities', 'types', 'members', 'actions', 'audit_events'] as $k) {
            $this->assertArrayHasKey($k, $json);
        }
        foreach (['id', 'title', 'type', 'status', 'priority', 'risk', 'page', 'element', 'assignee', 'ai', 'manual', 'current', 'proposed', 'reason', 'evidence', 'created', 'history', 'comments', 'attempts', 'max_attempts'] as $k) {
            $this->assertArrayHasKey($k, $json['actions'][0]);
        }
        $this->assertSame('/products/a', $json['actions'][0]['page']);
        $this->assertSame('high', $json['types']['redirect_create']['risk']);
        $this->assertTrue($json['meta']['can_decide']);
        $this->assertFalse($json['meta']['integration']);
    }

    public function test_guests_and_non_members_cannot_use_it(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project);

        $this->actingAs(User::factory()->create())->get($this->url($project))->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson($this->url($project, "/{$a->id}/approve"))->assertNotFound();
        auth()->logout();
        $this->get($this->url($project))->assertRedirect('/login');
    }

    public function test_an_action_of_another_project_is_a_404(): void
    {
        $mine = $this->createProject();
        $other = $this->createProject();
        $foreign = $this->makeAction($other);

        $this->actingAs($mine->owner)->postJson($this->url($mine, "/{$foreign->id}/approve"))->assertNotFound();
        $this->assertSame(S::PendingApproval, $foreign->fresh()->status);
    }

    public function test_roles_on_every_write_route(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project);
        $viewer = $this->userWithRole($project, Role::Viewer);
        $editor = $this->userWithRole($project, Role::Editor);
        $id = $a->id;
        $decisions = [['post', "/{$id}/approve", []], ['post', "/{$id}/reject", ['reason' => 'not wanted']], ['post', "/{$id}/schedule", ['when' => now()->addDay()->toIso8601String()]], ['post', "/{$id}/unschedule", []],
            ['post', "/{$id}/reopen", []], ['post', "/{$id}/retry", []], ['post', "/{$id}/confirmation", []], ['post', '/sync', []], ['post', '/bulk-approve', ['ids' => [$id]]]];
        $editing = [['post', "/{$id}/submit", []], ['patch', "/{$id}", ['value' => 'x']], ['post', "/{$id}/assign", ['user_id' => null]], ['post', "/{$id}/comments", ['body' => 'hello']], ['post', "/{$id}/complete", ['note' => 'done']]];

        foreach ([$viewer, $editor] as $u) {
            foreach ($decisions as [$m, $p, $body]) {
                $this->actingAs($u)->json($m, $this->url($project, $p), $body)->assertForbidden();
            }
        }
        foreach ($editing as [$m, $p, $body]) {
            $this->actingAs($viewer)->json($m, $this->url($project, $p), $body)->assertForbidden();
        }
        $this->assertSame(S::PendingApproval, $a->fresh()->status);
        // Editors may edit, assign and comment.
        $this->actingAs($editor)->patchJson($this->url($project, "/{$id}"), ['value' => 'Better title for A'])->assertOk();
        $this->actingAs($editor)->postJson($this->url($project, "/{$id}/comments"), ['body' => 'Looks right'])->assertOk();
        $this->actingAs($editor)->postJson($this->url($project, "/{$id}/assign"), ['user_id' => $editor->id])->assertOk();
    }

    public function test_manager_approves_a_low_risk_action_and_nothing_runs_without_an_integration(): void
    {
        Queue::fake();
        $project = $this->createProject();
        $a = $this->makeAction($project);
        $manager = $this->userWithRole($project, Role::SeoManager);

        $res = $this->actingAs($manager)->postJson($this->url($project, "/{$a->id}/approve"), ['comment' => 'Fine by me'])->assertOk();
        $fresh = $a->fresh();
        $this->assertSame(S::Approved, $fresh->status);
        $this->assertSame([$manager->id, 'New title for A'], [$fresh->approved_by, $fresh->effectiveValue()]);
        $this->assertNotNull($fresh->approved_at);
        $this->assertSame(Action::hashValue('New title for A'), $fresh->approved_value_hash);
        $this->assertStringContainsString('Connect a website integration', (string) $fresh->execution_message);
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('action_status_history', ['action_id' => $a->id, 'to_status' => 'approved', 'user_id' => $manager->id, 'note' => 'Fine by me']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.approved', 'subject_id' => $a->id, 'user_id' => $manager->id]);
        $this->assertSame('approved', collect($res->json('ac.actions'))->firstWhere('id', $a->id)['status']);
    }

    public function test_approve_and_run_queues_the_job_when_an_integration_exists(): void
    {
        Queue::fake();
        $this->fakeExecutor();
        $project = $this->createProject();
        $a = $this->makeAction($project);

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/approve"))->assertOk();

        Queue::assertPushedOn('execution', ExecuteActionJob::class, fn ($job) => $job->actionId === $a->id);
        $this->assertSame(S::Approved, $a->fresh()->status);   // approved is not completed: only the job can complete it
    }

    public function test_duplicate_approval_is_refused(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project);
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/approve"))->assertOk();

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/approve"))->assertStatus(409)->assertJsonPath('ac.actions.0.status', 'approved');
        $this->assertSame(1, ActionStatusHistory::query()->where('action_id', $a->id)->where('to_status', 'approved')->count());
    }

    public function test_an_empty_or_invalid_proposed_value_cannot_be_approved(): void
    {
        $project = $this->createProject();
        $empty = $this->makeAction($project, S::PendingApproval, ['proposed_value' => null]);
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$empty->id}/approve"))->assertStatus(422);
        $this->assertSame(S::PendingApproval, $empty->fresh()->status);

        $bad = $this->makeAction($project, S::PendingApproval, ['type' => 'canonical_update', 'proposed_value' => 'not a url']);
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$bad->id}/confirmation"))->assertStatus(422);
    }

    public function test_high_risk_needs_a_server_token_and_the_typed_phrase(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::PendingApproval, ['type' => 'redirect_create', 'proposed_value' => '/offers', 'current_value' => '/sale answers 404']);
        $owner = $project->owner;
        $url = $this->url($project, "/{$a->id}/approve");

        $this->actingAs($owner)->postJson($url)->assertStatus(422);                                        // no token, no phrase
        $token = $this->actingAs($owner)->postJson($this->url($project, "/{$a->id}/confirmation"))->assertOk()->json('token');
        $this->assertSame(40, strlen($token));
        $this->assertNotSame($token, $a->fresh()->confirmation_hash);                                      // only the hash is stored
        $this->actingAs($owner)->postJson($url, ['confirmation_token' => $token, 'phrase' => 'confirm'])->assertStatus(422);   // wrong phrase
        $this->actingAs($owner)->postJson($url, ['confirmation_token' => 'x'.$token, 'phrase' => 'CONFIRM'])->assertStatus(422); // wrong token
        $this->assertSame(S::PendingApproval, $a->fresh()->status);

        $this->actingAs($owner)->postJson($url, ['confirmation_token' => $token, 'phrase' => 'CONFIRM'])->assertOk();
        $fresh = $a->fresh();
        $this->assertSame(S::Approved, $fresh->status);
        $this->assertNotNull($fresh->confirmed_high_risk_at);
        $this->assertSame($owner->id, $fresh->confirmed_by);
        $this->assertNull($fresh->confirmation_hash);                                                       // one time only
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.high_risk_confirmed', 'subject_id' => $a->id]);
    }

    public function test_high_risk_token_expires_and_is_bound_to_the_user_and_the_action(): void
    {
        $project = $this->createProject();
        $manager = $this->userWithRole($project, Role::SeoManager);
        $a = $this->makeAction($project, S::PendingApproval, ['type' => 'page_delete', 'proposed_value' => null]);
        $b = $this->makeAction($project, S::PendingApproval, ['type' => 'page_delete', 'proposed_value' => null]);
        $token = $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/confirmation"))->json('token');

        $this->actingAs($manager)->postJson($this->url($project, "/{$a->id}/approve"), ['confirmation_token' => $token, 'phrase' => 'CONFIRM'])->assertStatus(422);   // another user
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$b->id}/approve"), ['confirmation_token' => $token, 'phrase' => 'CONFIRM'])->assertStatus(422); // another action
        $this->travel(11)->minutes();
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/approve"), ['confirmation_token' => $token, 'phrase' => 'CONFIRM'])->assertStatus(422);   // expired
        $this->assertSame(S::PendingApproval, $a->fresh()->status);
    }

    public function test_bulk_approve_takes_low_risk_only(): void
    {
        $project = $this->createProject();
        $low = $this->makeAction($project);
        $high = $this->makeAction($project, S::PendingApproval, ['type' => 'redirect_create', 'proposed_value' => '/offers']);
        $manual = $this->makeAction($project, S::Recommended, ['type' => 'manual_task', 'proposed_value' => null]);

        $json = $this->actingAs($project->owner)->postJson($this->url($project, '/bulk-approve'), ['ids' => [$low->id, $high->id, $manual->id]])->assertOk()->json();

        $this->assertSame([$low->id], $json['approved']);
        $this->assertArrayHasKey((string) $high->id, $json['skipped']);
        $this->assertSame([S::Approved, S::PendingApproval, S::Recommended], [$low->fresh()->status, $high->fresh()->status, $manual->fresh()->status]);
    }

    public function test_reject_needs_a_reason_and_clears_the_approval(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Approved);

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/reject"), ['reason' => 'no'])->assertStatus(422);
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/reject"), ['reason' => 'Brand name must stay in the title'])->assertOk();
        $fresh = $a->fresh();
        $this->assertSame([S::Rejected, 'Brand name must stay in the title', null], [$fresh->status, $fresh->rejected_reason, $fresh->approved_by]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.rejected', 'subject_id' => $a->id]);

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/reject"), ['reason' => 'again and again'])->assertStatus(409);
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/reopen"))->assertOk();
        $this->assertSame(S::PendingApproval, $a->fresh()->status);
    }

    public function test_editing_after_approval_cancels_the_approval(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Scheduled);
        $editor = $this->userWithRole($project, Role::Editor);

        $this->actingAs($editor)->patchJson($this->url($project, "/{$a->id}"), ['value' => 'A different title'])->assertOk();
        $fresh = $a->fresh();
        $this->assertSame(S::PendingApproval, $fresh->status);
        $this->assertSame([null, null, 'A different title', 'New title for A'], [$fresh->approved_by, $fresh->scheduled_for, $fresh->edited_value, $fresh->proposed_value]);
        $log = AuditLog::query()->where('event', 'action.edited')->where('subject_id', $a->id)->firstOrFail();
        $this->assertSame('A different title', $log->meta['new_value']);
        $this->assertSame('New title for A', $log->meta['old_value']);
    }

    public function test_editing_validates_and_ignores_forged_fields(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project);

        $this->actingAs($project->owner)->patchJson($this->url($project, "/{$a->id}"), ['value' => ''])->assertStatus(422);
        $this->actingAs($project->owner)->patchJson($this->url($project, "/{$a->id}"), ['value' => 'New title for A'])->assertStatus(422);   // unchanged
        $this->actingAs($project->owner)->patchJson($this->url($project, "/{$a->id}"), ['value' => 'Fresh title', 'status' => 'completed', 'risk_level' => 'high', 'approved_by' => $project->owner->id])->assertOk();
        $fresh = $a->fresh();
        $this->assertSame([S::PendingApproval, null, 'low'], [$fresh->status, $fresh->approved_by, $fresh->risk_level]);
    }

    public function test_schedule_rules_and_unschedule(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Approved);
        $url = $this->url($project, "/{$a->id}/schedule");

        $this->actingAs($project->owner)->postJson($url, ['when' => now()->subHour()->toIso8601String()])->assertStatus(422);
        $this->actingAs($project->owner)->postJson($url, ['when' => now()->addDays(91)->toIso8601String()])->assertStatus(422);
        $this->actingAs($project->owner)->postJson($url, ['when' => 'garbage'])->assertStatus(422);
        $when = now()->addDays(2)->startOfMinute();
        $this->actingAs($project->owner)->postJson($url, ['when' => $when->copy()->setTimezone('Asia/Karachi')->toIso8601String()])->assertOk();
        $this->assertSame(S::Scheduled, $a->fresh()->status);
        $this->assertSame($when->utc()->toDateTimeString(), $a->fresh()->scheduled_for->utc()->toDateTimeString());   // the zone offset was converted to UTC

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/unschedule"))->assertOk();
        $this->assertSame([S::Approved, null], [$a->fresh()->status, $a->fresh()->scheduled_for]);
    }

    public function test_assign_comment_and_notifications(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project);
        $editor = $this->userWithRole($project, Role::Editor);
        $outsider = User::factory()->create();

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/assign"), ['user_id' => $outsider->id])->assertStatus(422);
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/assign"), ['user_id' => $editor->id])->assertOk();
        $this->assertSame($editor->id, $a->fresh()->assigned_to);
        $this->assertSame(1, $editor->notifications()->count());
        $this->assertSame('action.assigned', $editor->notifications()->first()->data['type']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.assigned', 'subject_id' => $a->id]);

        $this->actingAs($editor)->postJson($this->url($project, "/{$a->id}/comments"), ['body' => 'x'])->assertStatus(422);
        $this->actingAs($editor)->postJson($this->url($project, "/{$a->id}/comments"), ['body' => 'On it.'])->assertOk()->assertJsonPath('ac.actions.0.comments.0.text', 'On it.');
        $this->assertSame(1, ActionComment::query()->where('action_id', $a->id)->count());

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/approve"))->assertOk();
        $this->assertSame(2, $editor->notifications()->count());   // told about the approval too
    }

    public function test_manual_task_is_completed_by_hand_and_never_approved(): void
    {
        $project = $this->createProject();
        $manual = $this->makeAction($project, S::Recommended, ['type' => 'manual_task', 'proposed_value' => null]);
        $normal = $this->makeAction($project);
        $editor = $this->userWithRole($project, Role::Editor);

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$manual->id}/approve"))->assertStatus(422);
        $this->actingAs($editor)->postJson($this->url($project, "/{$manual->id}/complete"), ['note' => 'x'])->assertStatus(422);
        $this->actingAs($editor)->postJson($this->url($project, "/{$manual->id}/complete"), ['note' => 'Rewrote the intro by hand'])->assertOk();
        $this->assertSame(S::Completed, $manual->fresh()->status);
        $this->assertNotNull($manual->fresh()->completed_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.completed_manually', 'subject_id' => $manual->id]);

        $this->actingAs($editor)->postJson($this->url($project, "/{$normal->id}/complete"), ['note' => 'I did it'])->assertStatus(409);   // not a manual task
        $this->assertSame(S::PendingApproval, $normal->fresh()->status);
    }

    public function test_retry_respects_the_attempt_limit(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Failed);
        $a->forceFill(['attempts' => 3])->save();
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/retry"))->assertStatus(422);

        $a->forceFill(['attempts' => 1, 'last_error' => 'boom'])->save();
        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/retry"))->assertOk();
        $fresh = $a->fresh();
        $this->assertSame([S::Approved, null], [$fresh->status, $fresh->last_error]);
    }

    public function test_approving_is_blocked_while_the_recommendation_is_dismissed(): void
    {
        $project = $this->createProject();
        $rec = Recommendation::create(['project_id' => $project->id, 'subject_hash' => sha1('x'), 'category' => 'onpage', 'source' => 'onpage', 'title' => 'T', 'problem' => 'p', 'why' => 'w',
            'steps' => [], 'evidence' => [], 'priority' => 'high', 'impact' => 'high', 'effort' => 'low', 'status' => 'dismissed']);
        $a = $this->makeAction($project, S::PendingApproval, ['recommendation_id' => $rec->id]);

        $this->actingAs($project->owner)->postJson($this->url($project, "/{$a->id}/approve"))->assertStatus(422);
        $this->assertSame(S::PendingApproval, $a->fresh()->status);
    }

    public function test_csv_export_respects_filters_and_neutralises_formulas(): void
    {
        $project = $this->createProject();
        $this->makeAction($project, S::PendingApproval, ['title' => '=HYPERLINK("http://evil","x")']);
        $this->makeAction($project, S::Rejected, ['title' => 'Rejected one']);

        $all = $this->actingAs($project->owner)->get($this->url($project, '/export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Rejected one', $all);
        $this->assertStringNotContainsString('"=HYPERLINK', $all);
        $only = $this->actingAs($project->owner)->get($this->url($project, '/export?status=rejected'))->streamedContent();
        $this->assertStringContainsString('Rejected one', $only);
        $this->assertStringNotContainsString('HYPERLINK', $only);
        $this->actingAs($project->owner)->get($this->url($project, '/export?status=bogus'))->assertSessionHasErrors('status');
    }

    public function test_user_text_in_the_page_is_escaped(): void
    {
        $project = $this->createProject();
        $this->makeAction($project, S::PendingApproval, ['proposed_value' => '<script>alert(1)</script>Title']);
        $html = $this->actingAs($project->owner)->get($this->url($project))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_notification_is_in_app_only(): void
    {
        $this->assertSame(['database'], (new ActionNotification(new Action, 'x', 'y'))->via(new User));
    }
}
