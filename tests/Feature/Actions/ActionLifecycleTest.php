<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Contracts\ExecutionContract;
use App\Contracts\LlmClient;
use App\Enums\ActionStatus as S;
use App\Enums\Role;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\AuditLog;
use App\Models\Issue;
use App\Models\Page;
use App\Models\User;
use App\Services\Actions\ActionPageReader;
use App\Services\Actions\ActionStaleness;
use App\Services\Actions\ActionVerifier;
use App\Services\Actions\ActionWorkflow;
use App\Services\Ai\RecommendationService;
use App\Services\Ai\UnconfiguredLlmClient;
use App\Services\Crawler\FakeHttpFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** Staleness with unknown values, rule-based proposals, owner notifications, detected_at, and the whole chain end to end. */
class ActionLifecycleTest extends TestCase
{
    use BuildsActions, BuildsAiData, RefreshDatabase;

    private function html(string $title): string
    {
        return '<html><head><title>'.$title.'</title></head><body><h1>Hi</h1></body></html>';
    }

    private function approvedTitle(bool $known, ?string $current): Action
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Approved, ['current_known' => $known, 'current_value' => $current]);

        return $a;
    }

    // ---- staleness ----------------------------------------------------------------------------------------------

    public function test_an_unknown_original_value_is_not_stale_and_the_live_value_becomes_the_stored_baseline(): void
    {
        $exec = $this->fakeExecutor();
        $a = $this->approvedTitle(false, null);
        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->html('What the page really had'));
        $staleness = app(ActionStaleness::class);

        $this->assertNull($staleness->isStale($a));                       // unknown: not proof of change
        (new ExecuteActionJob($a->id))->handle(app(ExecutionContract::class), app(ActionWorkflow::class), app(ActionVerifier::class), $staleness);

        $fresh = $a->fresh();
        $this->assertSame(1, $exec->calls);                                // it was NOT failed as stale
        $this->assertSame([true, 'What the page really had'], [$fresh->current_known, $fresh->current_value]);   // previous value stored before the write
    }

    public function test_an_unknown_original_that_cannot_be_read_blocks_the_write_instead_of_guessing(): void
    {
        $exec = $this->fakeExecutor();
        $a = $this->approvedTitle(false, null);
        app(FakeHttpFetcher::class)->addError($a->target_ref);
        (new ExecuteActionJob($a->id))->handle(app(ExecutionContract::class), app(ActionWorkflow::class), app(ActionVerifier::class), app(ActionStaleness::class));

        $this->assertSame([0, S::Failed], [$exec->calls, $a->fresh()->status]);
        $this->assertStringContainsString('cannot be stored before the change', (string) $a->fresh()->last_error);
    }

    public function test_a_known_empty_value_is_a_real_value_and_a_real_change_is_still_detected(): void
    {
        $s = app(ActionStaleness::class);
        $same = $this->approvedTitle(true, '');
        app(FakeHttpFetcher::class)->addPage($same->target_ref, '<html><head></head><body></body></html>');   // page still has no title
        $this->assertFalse($s->isStale($same));

        $changed = $this->approvedTitle(true, '');
        app(FakeHttpFetcher::class)->addPage($changed->target_ref, $this->html('Somebody added a title'));
        $this->assertTrue($s->isStale($changed));

        $moved = $this->approvedTitle(true, 'Old title');
        app(FakeHttpFetcher::class)->addPage($moved->target_ref, $this->html('Other   title'));
        $this->assertTrue($s->isStale($moved));
        app(FakeHttpFetcher::class)->addPage($moved->target_ref, $this->html('Old   title'));   // whitespace only is not a change
        $this->assertFalse($s->isStale($moved));
    }

    public function test_an_unreachable_or_erroring_page_is_not_proof_of_change(): void
    {
        $s = app(ActionStaleness::class);
        $down = $this->approvedTitle(true, 'Old title');
        app(FakeHttpFetcher::class)->addError($down->target_ref);
        $this->assertNull($s->isStale($down));
        $err = $this->approvedTitle(true, 'Old title');
        app(FakeHttpFetcher::class)->addPage($err->target_ref, 'oops', 503);
        $this->assertNull($s->isStale($err));
    }

    // ---- creation: rule-based values, detected_at ---------------------------------------------------------------

    public function test_rule_based_recommendations_get_a_labelled_value_a_known_original_and_the_real_detection_time(): void
    {
        [$project, $crawl] = $this->projectWithIssues();
        $page = Page::query()->where('project_id', $project->id)->where('url', 'like', '%/products/a')->first();
        $page->forceFill(['title' => 'Product A the very best product for every purpose you can possibly imagine | Shop', 'h1' => ['Product A']])->save();
        Issue::query()->where('project_id', $project->id)->delete();
        $issue = $this->addIssue($crawl, 'TITLE_TOO_LONG', $page);
        $issue->forceFill(['first_seen_at' => now()->subDays(9)])->save();
        $this->llm()->replyUsing(fn ($q) => $this->adaptiveReply($q));
        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);   // no AI key
        app(RecommendationService::class)->run($project);

        $a = Action::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame('meta_title_update', $a->type->value);
        $this->assertSame(['rule', true], [$a->value_source, $a->current_known]);
        $this->assertLessThanOrEqual(60, mb_strlen((string) $a->proposed_value));
        $this->assertStringContainsString('not a verified value', (string) $a->value_note);
        $this->assertFalse($a->is_ai);
        $this->assertSame(S::PendingApproval, $a->status);                 // still needs a manager's approval
        $this->assertSame(now()->subDays(9)->toDateString(), $a->detected_at->toDateString());
    }

    public function test_when_no_safe_value_exists_the_action_says_why_and_waits_for_a_person(): void
    {
        [$project, $crawl] = $this->projectWithIssues();
        Issue::query()->where('project_id', $project->id)->delete();
        $page = Page::query()->where('project_id', $project->id)->first();
        $this->addIssue($crawl, 'IMG_ALT_MISSING', $page);
        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);
        app(RecommendationService::class)->run($project);

        $a = Action::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame([S::Recommended, null], [$a->status, $a->value_source]);
        $this->assertStringContainsString('Write it by hand', (string) $a->value_note);
    }

    public function test_editing_marks_the_value_as_person_written(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::PendingApproval, ['value_source' => 'rule']);
        $this->actingAs($project->owner)->patchJson("/projects/{$project->id}/actions/{$a->id}", ['value' => 'My own title'])->assertOk();

        $this->assertSame('person', $a->fresh()->value_source);
    }

    // ---- notifications ------------------------------------------------------------------------------------------

    public function test_owners_and_managers_are_told_once_about_a_new_pending_approval(): void
    {
        $project = $this->createProject();
        $manager = $this->userWithRole($project, Role::SeoManager);
        $editor = $this->userWithRole($project, Role::Editor);
        $viewer = $this->userWithRole($project, Role::Viewer);
        $a = $this->makeAction($project, S::Recommended);

        $this->actingAs($editor)->postJson("/projects/{$project->id}/actions/{$a->id}/submit")->assertOk();

        foreach ([$project->owner, $manager] as $u) {
            $this->assertSame(1, $u->notifications()->where('data->type', 'action.pending_approval')->count());
            $this->assertSame($a->id, $u->notifications()->first()->data['action_id']);
        }
        $this->assertSame(0, $editor->notifications()->count());           // not a decider, and the one who sent it
        $this->assertSame(0, $viewer->notifications()->count());

        // Edit after approval sends it back to pending: no second unread notice for the same action.
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/{$a->id}/approve")->assertOk();
        $this->actingAs($editor)->patchJson("/projects/{$project->id}/actions/{$a->id}", ['value' => 'Changed title'])->assertOk();
        $this->assertSame(1, $manager->notifications()->where('data->type', 'action.pending_approval')->count());
        $manager->unreadNotifications->markAsRead();                         // once read, a new episode may notify again
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/{$a->id}/reject", ['reason' => 'not good'])->assertOk();
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/{$a->id}/reopen")->assertOk();
        $this->assertSame(2, $manager->notifications()->where('data->type', 'action.pending_approval')->count());
    }

    public function test_the_person_who_causes_the_pending_state_is_not_notified_about_it(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Recommended);
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/{$a->id}/submit")->assertOk();

        $this->assertSame(0, $project->owner->notifications()->count());
    }

    // ---- counts -------------------------------------------------------------------------------------------------

    public function test_the_page_data_carries_real_totals_per_status(): void
    {
        $project = $this->createProject();
        $this->makeAction($project, S::PendingApproval);
        $this->makeAction($project, S::PendingApproval);
        $this->makeAction($project, S::Rejected);
        $meta = $this->actingAs($project->owner)->getJson("/projects/{$project->id}/actions/data")->json('meta');

        $this->assertSame([3, 2, 1, true], [$meta['total'], $meta['counts']['pending_approval'], $meta['counts']['rejected'], $meta['pagination']['total'] === 3]);
    }

    // ---- the whole chain ----------------------------------------------------------------------------------------

    public function test_recommendation_to_verified_execution_with_audit_trail(): void
    {
        [$project, $crawl] = $this->projectWithIssues();
        $page = Page::query()->where('project_id', $project->id)->where('url', 'like', '%/products/a')->first();
        $page->forceFill(['title' => 'Product A the very best product for every purpose you can possibly imagine | Shop'])->save();
        Issue::query()->where('project_id', $project->id)->delete();
        $this->addIssue($crawl, 'TITLE_TOO_LONG', $page);
        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);
        $manager = $this->userWithRole($project, Role::SeoManager);
        $editor = $this->userWithRole($project, Role::Editor);
        $base = "/projects/{$project->id}/actions";
        $exec = $this->fakeExecutor();   // bound before the first request: the router keeps controller instances for the whole test

        // 1. Module 8 writes the recommendation; Module 9 persists the action.
        app(RecommendationService::class)->run($project);
        $action = Action::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertNotNull($action->recommendation_id);
        $this->assertSame(S::PendingApproval, $action->status);
        $proposed = $action->proposed_value;

        // 2. Review: visible to everyone in the project; the editor cannot decide.
        $this->actingAs($editor)->getJson("$base/data")->assertOk()->assertJsonPath('actions.0.proposed', $proposed);
        $this->actingAs($editor)->postJson("$base/{$action->id}/approve")->assertForbidden();
        $this->assertSame(S::PendingApproval, $action->fresh()->status);

        // 3. Approve (an integration exists and runs the job right away on the sync test queue).
        $url = $action->target_ref;
        $fetcher = app(FakeHttpFetcher::class);
        $fetcher->addPage($url, $this->html((string) $page->title));                       // what the live site has now
        Queue::fake();
        $this->actingAs($manager)->postJson("$base/{$action->id}/approve", ['comment' => 'Looks right'])->assertOk();
        Queue::assertPushedOn('execution', ExecuteActionJob::class);
        $this->assertSame(S::Approved, $action->fresh()->status);                           // queued is not completed
        $this->assertSame(0, $exec->calls);

        // 4. The worker runs it. The site now shows the new title, so verification passes.
        $fetcher->addPage($url, $this->html((string) $proposed));
        $page->forceFill(['title' => $page->title])->save();
        Action::query()->whereKey($action->id)->update(['current_value' => $page->title]);
        (new ExecuteActionJob($action->id))->handle(app(ExecutionContract::class), app(ActionWorkflow::class), app(ActionVerifier::class), new class(app(ActionPageReader::class)) extends ActionStaleness
        {
            public function isStale(Action $action): ?bool
            {
                return false;   // the live page was swapped to the "after" state above; the stale check ran before the write in reality
            }
        });

        $done = $action->fresh();
        $this->assertSame([S::Completed, 'verified', 1], [$done->status, $done->verification_status, $done->attempts]);
        $this->assertSame(1, $exec->calls);
        $this->assertSame(['success', 'verified'], [ActionRun::query()->where('action_id', $action->id)->value('status'), ActionRun::query()->where('action_id', $action->id)->value('verification')]);

        // 5. The audit trail names who did what, in order.
        $events = AuditLog::query()->where('subject_type', Action::class)->where('subject_id', $action->id)->orderBy('id')->pluck('event')->all();
        foreach (['action.created', 'action.submitted', 'action.approved', 'action.execution_started', 'action.completed', 'action.verified'] as $e) {
            $this->assertContains($e, $events, $e);
        }
        $this->assertLessThan(array_search('action.completed', $events), array_search('action.approved', $events));
        $this->assertSame($manager->id, AuditLog::query()->where('event', 'action.approved')->where('subject_id', $action->id)->value('user_id'));
        $this->actingAs($manager)->getJson("$base/data")->assertJsonPath('actions.0.status', 'completed')->assertJsonPath('actions.0.verification.status', 'verified');
    }

    public function test_a_failed_execution_is_never_reported_as_success_and_a_rejected_action_never_runs(): void
    {
        $project = $this->createProject();
        $failing = $this->makeAction($project, S::Approved);
        $rejected = $this->makeAction($project, S::PendingApproval);
        $exec = $this->fakeExecutor('failure');
        app(FakeHttpFetcher::class)->addPage($failing->target_ref, $this->html('Old title'));
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/{$rejected->id}/reject", ['reason' => 'Not wanted here'])->assertOk();

        foreach ([$failing, $rejected] as $a) {
            (new ExecuteActionJob($a->id))->handle(app(ExecutionContract::class), app(ActionWorkflow::class), app(ActionVerifier::class), app(ActionStaleness::class));
        }

        $this->assertSame([S::Failed, null, S::Rejected], [$failing->fresh()->status, $failing->fresh()->completed_at, $rejected->fresh()->status]);
        $this->assertSame(1, $exec->calls);                                  // only the approved one was ever attempted
        $this->assertSame(0, ActionRun::query()->where('action_id', $rejected->id)->count());
        $this->assertInstanceOf(User::class, $project->owner);
    }
}
