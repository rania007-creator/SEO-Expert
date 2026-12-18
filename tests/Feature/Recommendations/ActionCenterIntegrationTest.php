<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Enums\ActionStatus;
use App\Enums\Role;
use App\Models\Action;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use App\Services\Ai\RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** Module 8 -> Module 9: a recommendation becomes ONE Action Center action, linked both ways, behind the existing approval rules. */
class ActionCenterIntegrationTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    /** @return array{0: Project, 1: Recommendation} */
    private function seeded(): array
    {
        [$project] = $this->projectWithIssues();
        app(RecommendationService::class)->run($project);

        return [$project, Recommendation::query()->where('project_id', $project->id)->firstOrFail()];
    }

    private function send(int $projectId, int $recId)
    {
        return $this->postJson("/projects/{$projectId}/actions/from-recommendation/{$recId}");
    }

    private function dataRow(Project $p, Recommendation $r): array
    {
        return collect($this->actingAs($p->owner)->getJson("/projects/{$p->id}/recommendations/data")->json('recommendations'))->firstWhere('id', $r->id);
    }

    public function test_sending_creates_one_linked_action_that_still_needs_approval_and_executes_nothing(): void
    {
        [$project, $rec] = $this->seeded();
        $manager = $this->userWithRole($project, Role::SeoManager);

        $res = $this->actingAs($manager)->postJson("/projects/{$project->id}/actions/from-recommendation/{$rec->id}")->assertSuccessful();

        $action = Action::query()->where('recommendation_id', $rec->id)->sole();
        $this->assertSame($action->id, $res->json('action_id'));
        $this->assertSame($project->id, $action->project_id);
        $this->assertContains($action->status, [ActionStatus::Recommended, ActionStatus::PendingApproval], 'a new action waits for a person; it is never approved or run by Module 8');
        $this->assertNull($action->approved_by);
        $this->assertNull($action->executed_at);
        $this->assertSame($rec->risk, $action->risk_level->value ?? $action->risk_level);

        // The recommendation and its evidence are untouched.
        $fresh = $rec->fresh();
        $this->assertEquals($rec->evidence, $fresh->evidence);
        $this->assertSame($rec->title, $fresh->title);
        $this->assertSame($rec->status, $fresh->status);
    }

    public function test_sending_twice_never_creates_a_second_action(): void
    {
        [$project, $rec] = $this->seeded();
        $this->actingAs($project->owner);

        $first = $this->send($project->id, $rec->id)->assertSuccessful();
        $second = $this->send($project->id, $rec->id)->assertSuccessful();

        $this->assertSame($first->json('action_id'), $second->json('action_id'));
        $this->assertSame(1, Action::query()->where('recommendation_id', $rec->id)->count());
        $this->assertFalse($second->json('created'));
    }

    public function test_only_owners_and_seo_managers_may_send_and_a_dismissed_recommendation_is_refused(): void
    {
        [$project, $rec] = $this->seeded();
        Action::query()->where('recommendation_id', $rec->id)->delete();   // start without the action the creation event may already have made

        foreach ([Role::Editor, Role::Viewer] as $role) {
            $this->actingAs($this->userWithRole($project, $role));
            $this->send($project->id, $rec->id)->assertForbidden();
        }
        $this->actingAs(User::factory()->create());
        $this->send($project->id, $rec->id)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->send($project->id, $rec->id)->assertUnauthorized();
        $this->assertSame(0, Action::query()->where('recommendation_id', $rec->id)->count());

        $rec->update(['status' => 'dismissed']);
        $this->actingAs($project->owner);
        $this->send($project->id, $rec->id)->assertStatus(422);
        $this->assertSame(0, Action::query()->where('recommendation_id', $rec->id)->count());
    }

    public function test_another_projects_recommendation_cannot_be_sent_from_this_project(): void
    {
        [$project, $rec] = $this->seeded();
        $other = $this->createProject();
        Action::query()->delete();

        $this->actingAs($other->owner);
        $this->send($other->id, $rec->id)->assertNotFound();
        $this->assertSame(0, Action::query()->count());
    }

    public function test_the_recommendation_page_data_links_to_the_action_and_the_action_page_opens_it(): void
    {
        [$project, $rec] = $this->seeded();
        $this->actingAs($project->owner);
        $this->send($project->id, $rec->id)->assertSuccessful();
        $action = Action::query()->where('recommendation_id', $rec->id)->sole();

        $row = $this->dataRow($project, $rec);

        $this->assertSame($action->id, $row['action']['id']);
        $this->assertSame(route('actions.index', $project).'?open='.$action->id, $row['action']['href']);
        $this->assertSame($action->status->value, $row['action']['status']);
        $this->getJson("/projects/{$project->id}/actions/{$action->id}")->assertOk()->assertJsonPath('action.id', $action->id);
        $this->get($row['action']['href'])->assertOk()->assertSee('open', false);
    }

    public function test_the_link_never_points_to_another_projects_action(): void
    {
        [$project, $rec] = $this->seeded();
        $other = $this->createProject();
        // An action of ANOTHER project that (through bad data) names this recommendation must never be linked.
        $this->actingAs($project->owner);
        $this->send($project->id, $rec->id)->assertSuccessful();
        DB::table('actions')->where('recommendation_id', $rec->id)->update(['project_id' => $other->id]);

        $row = $this->dataRow($project, $rec);

        $this->assertNull($row['action']);
    }

    public function test_approval_rules_of_module_9_still_apply_to_the_created_action(): void
    {
        [$project, $rec] = $this->seeded();
        $this->actingAs($project->owner);
        $this->send($project->id, $rec->id)->assertSuccessful();
        $action = Action::query()->where('recommendation_id', $rec->id)->sole();

        // An editor cannot approve, whatever Module 8 did.
        $this->actingAs($this->userWithRole($project, Role::Editor));
        $this->postJson("/projects/{$project->id}/actions/{$action->id}/approve", [])->assertForbidden();
        $this->assertNotSame(ActionStatus::Approved, $action->fresh()->status);
    }

    public function test_module_8_code_still_cannot_reach_the_execution_layer(): void
    {
        foreach (['app/Services/Ai', 'app/Http/Controllers/Recommendations', 'app/Jobs/Ai'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->getExtension() === 'php') {
                    $code = (string) file_get_contents($f->getPathname());
                    $this->assertStringNotContainsString('ActionWorkflow', $code, $f->getFilename());
                    $this->assertStringNotContainsString('Models\\Action;', $code, $f->getFilename());
                }
            }
        }
    }
}
