<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Enums\ActionStatus as S;
use App\Enums\Role;
use App\Models\Action;
use App\Models\ActionComment;
use App\Models\User;
use App\Services\Actions\ActionQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Server-side search, filters, sort and pagination of the Action Center list. */
class ActionPaginationTest extends TestCase
{
    use BuildsActions, CreatesProjects, RefreshDatabase;

    private function data($project, string $qs = '', $user = null)
    {
        return $this->actingAs($user ?? $project->owner)->getJson("/projects/{$project->id}/actions/data".($qs ? '?'.$qs : ''));
    }

    /** Bulk-insert rows through the factory (the workflow is not needed to test reading). */
    private function many($project, int $n, array $attrs = []): void
    {
        $status = $attrs['status'] ?? S::PendingApproval;
        unset($attrs['status']);
        for ($i = 1; $i <= $n; $i++) {
            Action::factory()->status($status)->create($attrs + ['project_id' => $project->id, 'title' => sprintf('Fix title %03d', $i), 'priority' => ['high', 'medium', 'low'][$i % 3]]);
        }
    }

    public function test_the_list_is_paged_by_the_server_with_accurate_totals(): void
    {
        $project = $this->createProject();
        $this->many($project, 27);

        $p1 = $this->data($project, 'per=10&sort=title&dir=asc')->assertOk();
        $this->assertCount(10, $p1->json('actions'));
        $this->assertSame([1, 10, 27, 3, 1, 10], [$p1->json('meta.pagination.page'), $p1->json('meta.pagination.per_page'), $p1->json('meta.pagination.total'), $p1->json('meta.pagination.last_page'), $p1->json('meta.pagination.from'), $p1->json('meta.pagination.to')]);
        $this->assertSame('Fix title 001', $p1->json('actions.0.title'));

        $p3 = $this->data($project, 'per=10&sort=title&dir=asc&page=3');
        $this->assertSame([7, 21, 27], [count($p3->json('actions')), $p3->json('meta.pagination.from'), $p3->json('meta.pagination.to')]);
        $this->assertSame('Fix title 027', $p3->json('actions.6.title'));
        $this->assertSame(27, $p3->json('meta.total'));
    }

    public function test_invalid_page_numbers_and_options_never_break_the_page(): void
    {
        $project = $this->createProject();
        $this->many($project, 12);

        $this->assertSame(2, $this->data($project, 'page=99')->assertOk()->json('meta.pagination.page'));          // past the end → last page
        $this->assertSame(1, $this->data($project, 'page=-4')->assertOk()->json('meta.pagination.page'));
        $this->assertSame(1, $this->data($project, 'page=abc')->assertOk()->json('meta.pagination.page'));
        $this->assertSame(1, $this->data($project, 'page[]=2')->assertOk()->json('meta.pagination.page'));         // array input is ignored
        $r = $this->data($project, 'per=100000&sort=password;drop&dir=sideways&status=nope&risk=x&assignee=1;2&days=-5')->assertOk();
        $this->assertSame([10, 'priority', 'desc', 12], [$r->json('meta.pagination.per_page'), $r->json('meta.query.sort'), $r->json('meta.query.dir'), $r->json('meta.pagination.total')]);
    }

    public function test_search_and_every_filter_are_applied_in_the_database_and_combine(): void
    {
        $project = $this->createProject();
        $other = $this->userWithRole($project, Role::Editor);
        Action::factory()->create(['project_id' => $project->id, 'title' => 'Redirect the sale page', 'type' => 'redirect_create', 'priority' => 'high', 'target_ref' => 'https://x.test/sale']);
        Action::factory()->create(['project_id' => $project->id, 'title' => 'Fix 100% title_x', 'priority' => 'low', 'assigned_to' => $other->id]);
        Action::factory()->create(['project_id' => $project->id, 'title' => 'Fix 100 title', 'priority' => 'low']);
        $this->many($project, 5);

        $this->assertSame(1, $this->data($project, 'q=REDIRECT')->json('meta.pagination.total'));                      // case-insensitive
        $this->assertSame(1, $this->data($project, 'q=%2Fsale')->json('meta.pagination.total'));                       // matches the page path
        $this->assertSame(1, $this->data($project, 'q=100%25')->json('meta.pagination.total'));                        // % is a literal, not a wildcard
        $this->assertSame(1, $this->data($project, 'q=title_x')->json('meta.pagination.total'));                       // _ is a literal
        $this->assertSame(1, $this->data($project, 'risk=high')->json('meta.pagination.total'));
        $this->assertSame(1, $this->data($project, 'type=redirect_create')->json('meta.pagination.total'));
        $this->assertSame(1, $this->data($project, "assignee={$other->id}")->json('meta.pagination.total'));
        $this->assertSame(7, $this->data($project, 'assignee=none')->json('meta.pagination.total'));
        $this->assertSame(0, $this->data($project, 'q=redirect&priority=low')->json('meta.pagination.total'));          // filters combine
        $empty = $this->data($project, 'q=nothing-matches-this')->assertOk();
        $this->assertSame([[], 0, 0, 1], [$empty->json('actions'), $empty->json('meta.pagination.total'), $empty->json('meta.pagination.from'), $empty->json('meta.pagination.last_page')]);
        $this->assertSame(8, $empty->json('meta.total'));                                                               // the project total is unaffected by filters
    }

    public function test_status_filter_and_counts(): void
    {
        $project = $this->createProject();
        $this->many($project, 3, ['status' => S::PendingApproval]);
        $this->many($project, 2, ['status' => S::Rejected]);

        $r = $this->data($project, 'status=rejected');
        $this->assertSame([2, 5, 3], [$r->json('meta.pagination.total'), $r->json('meta.total'), $r->json('meta.counts.pending_approval')]);
        $this->assertSame(['rejected'], array_values(array_unique(array_column($r->json('actions'), 'status'))));
    }

    public function test_sorting_by_each_column_in_both_directions(): void
    {
        $project = $this->createProject();
        Action::factory()->status(S::Approved)->create(['project_id' => $project->id, 'title' => 'B', 'priority' => 'low', 'type' => 'redirect_create', 'target_ref' => 'https://x.test/z']);
        Action::factory()->status(S::PendingApproval)->create(['project_id' => $project->id, 'title' => 'A', 'priority' => 'high', 'target_ref' => 'https://x.test/a']);
        Action::factory()->status(S::Completed)->create(['project_id' => $project->id, 'title' => 'C', 'priority' => 'medium', 'target_ref' => 'https://x.test/m']);
        $titles = fn (string $qs) => array_column($this->data($project, $qs)->json('actions'), 'title');

        $this->assertSame(['A', 'C', 'B'], $titles('sort=priority&dir=desc'));
        $this->assertSame(['B', 'C', 'A'], $titles('sort=priority&dir=asc'));
        $this->assertSame(['B', 'C', 'A'], $titles('sort=risk&dir=desc'));   // B is high risk; the two low ones keep newest-first
        $this->assertSame(['A', 'B', 'C'], $titles('sort=title&dir=asc'));
        $this->assertSame(['C', 'B', 'A'], $titles('sort=title&dir=desc'));
        $this->assertSame(['A', 'C', 'B'], $titles('sort=page&dir=asc'));
        $this->assertSame(['A', 'B', 'C'], $titles('sort=status&dir=asc'));                                            // pending, approved, completed
        $this->assertSame(['C', 'A', 'B'], $titles('sort=created&dir=desc'));                                           // newest first (ids break the tie)
        $this->assertSame(['A', 'C', 'B'], $titles(''));                                                                // default: priority, high first
    }

    public function test_paging_through_a_sorted_list_never_repeats_or_skips_a_row(): void
    {
        $project = $this->createProject();
        $this->many($project, 23);   // many ties on priority: the id tiebreak keeps the order stable

        $seen = [];
        foreach ([1, 2, 3] as $page) {
            $seen = array_merge($seen, array_column($this->data($project, "per=10&page=$page")->json('actions'), 'id'));
        }

        $this->assertCount(23, $seen);
        $this->assertCount(23, array_unique($seen));
    }

    public function test_the_page_load_uses_the_same_filters_and_keeps_them_for_the_browser(): void
    {
        $project = $this->createProject();
        $this->many($project, 14);

        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}/actions?status=recommended&page=2&per=10&sort=title&dir=asc")->assertOk();
        $ac = $html->viewData('ac');
        $this->assertSame(['recommended', 'title', 'asc'], [$ac['meta']['query']['status'], $ac['meta']['query']['sort'], $ac['meta']['query']['dir']]);
    }

    public function test_other_projects_actions_are_never_returned_or_counted(): void
    {
        $mine = $this->createProject();
        $theirs = $this->createProject();
        $this->many($mine, 3);
        $this->many($theirs, 5, ['title' => 'Secret action of another project']);

        $r = $this->data($mine, 'q=secret');
        $this->assertSame([0, 3], [$r->json('meta.pagination.total'), $r->json('meta.total')]);
        $this->assertSame(3, $this->data($mine, 'per=100')->json('meta.pagination.total'));
        $this->assertSame([], array_values(array_filter($this->data($mine, 'per=100')->json('actions'), fn ($a) => str_contains($a['title'], 'Secret'))));
        // The board, the approval queue and the activity feed are scoped the same way.
        $all = $this->data($mine, 'per=100');
        $this->assertSame([], array_filter(array_merge($all->json('awaiting'), $all->json('activity'), $all->json('board.pending_approval') ?? []), fn ($r) => str_contains($r['title'], 'Secret')));
        $foreign = Action::query()->where('project_id', $theirs->id)->firstOrFail();
        $this->actingAs($mine->owner)->getJson("/projects/{$mine->id}/actions/{$foreign->id}")->assertNotFound();       // not through the single-action route either
        $this->actingAs($mine->owner)->getJson("/projects/{$theirs->id}/actions/data")->assertNotFound();             // and not by changing the project id (a project you are not in does not exist for you)
    }

    public function test_a_viewer_can_read_pages_and_a_non_member_cannot(): void
    {
        $project = $this->createProject();
        $this->many($project, 3);
        $viewer = $this->userWithRole($project, Role::Viewer);
        $stranger = User::factory()->create();

        $this->data($project, '', $viewer)->assertOk()->assertJsonPath('meta.pagination.total', 3);
        $this->data($project, '', $stranger)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson("/projects/{$project->id}/actions/data")->assertUnauthorized();
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_actions(): void
    {
        $small = $this->createProject();
        $this->many($small, 3);
        $big = $this->createProject();
        $this->many($big, 40);
        foreach (Action::query()->where('project_id', $big->id)->get() as $a) {   // history, comments, runs on every row
            ActionComment::query()->create(['action_id' => $a->id, 'user_id' => $big->owner_id, 'body' => 'note']);
        }
        $count = function ($project) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->data($project, 'per=50')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $a = $count($small);
        $b = $count($big);
        $this->assertSame($a, $b, "queries: small=$a big=$b");
        $this->assertLessThanOrEqual(30, $b);
    }

    public function test_the_board_and_overview_data_follow_the_filters_and_stay_small(): void
    {
        $project = $this->createProject();
        $this->many($project, 20, ['status' => S::PendingApproval]);
        $this->many($project, 2, ['status' => S::Rejected]);

        $r = $this->data($project, 'priority=high');
        $high = Action::query()->where('project_id', $project->id)->where('priority', 'high')->where('status', 'pending_approval')->count();
        $this->assertSame($high, $r->json('meta.board_counts.pending_approval'));
        $this->assertLessThanOrEqual(12, count($r->json('board.pending_approval')));
        $this->assertSame(['high'], array_values(array_unique(array_column($r->json('board.pending_approval'), 'priority'))));
        $this->assertLessThanOrEqual(6, count($r->json('awaiting')));
        $this->assertSame(22, $r->json('meta.total'));
    }

    public function test_one_action_can_be_opened_by_id_for_the_drawer(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project);

        $this->actingAs($project->owner)->getJson("/projects/{$project->id}/actions/{$a->id}")->assertOk()->assertJsonPath('action.id', $a->id)->assertJsonPath('action.history.0.status', 'detected');
    }

    public function test_the_export_uses_the_same_filters(): void
    {
        $project = $this->createProject();
        $this->many($project, 4, ['title' => 'Alpha fix']);
        $this->many($project, 3, ['title' => 'Beta fix']);

        $csv = $this->actingAs($project->owner)->get("/projects/{$project->id}/actions/export?q=beta&risk=low")->streamedContent();
        $this->assertSame(3, substr_count($csv, 'Beta fix'));
        $this->assertStringNotContainsString('Alpha fix', $csv);
        $this->assertSame(['priority', 'risk', 'status', 'title', 'created', 'page'], ActionQuery::SORTS);
    }
}
