<?php

declare(strict_types=1);

namespace Tests\Feature\Execution;

use App\Enums\ActionStatus as S;
use App\Enums\Role;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Integration;
use App\Models\Project;
use App\Services\Crawler\FakeHttpFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\ConnectsWebsite;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FakeWordPressSite;
use Tests\TestCase;

/** Module 10 pages and routes: roles, isolation, the connection form, secrets, preview, rollback and the sidebar link. */
class WebsiteHttpTest extends TestCase
{
    use BuildsActions, ConnectsWebsite, CreatesProjects, RefreshDatabase;

    /** Every Module 10 project route; merged into the authorization matrix (tests/Feature/Projects/AuthorizationMatrixTest.php). */
    public const ROUTE_NAMES = ['website.index', 'website.connect', 'website.test', 'website.disconnect', 'website.changes', 'website.changes.show', 'website.changes.preview', 'website.changes.rollback'];

    private function site(Project $p): FakeWordPressSite
    {
        $site = new FakeWordPressSite($p->domain, app(FakeHttpFetcher::class));
        $site->add(10, '/products/a', ['seo' => ['title' => 'Old title', 'description' => '', 'canonical' => '']]);

        return $site;
    }

    /** @return array<string, string> */
    private function wordpressForm(Project $p, array $over = []): array
    {
        return $over + ['provider' => 'wordpress', 'address' => 'https://'.$p->domain, 'username' => FakeWordPressSite::USER, 'password' => FakeWordPressSite::PASSWORD];
    }

    public function test_every_member_sees_the_pages_and_only_the_owner_sees_the_form(): void
    {
        $p = $this->createProject();
        $this->connectWordPress($p, $this->site($p));
        $a = $this->makeAction($p, S::Approved);

        foreach ([Role::Viewer, Role::Editor, Role::SeoManager] as $role) {
            $u = $this->userWithRole($p, $role);
            $this->actingAs($u)->get(route('website.index', $p))->assertOk()->assertSee('Connected')->assertDontSee('Test and connect');
            $this->actingAs($u)->get(route('website.changes', $p))->assertOk()->assertSee($a->title);
            $this->actingAs($u)->get(route('website.changes.show', [$p, $a->id]))->assertOk();
        }
        $this->actingAs($p->owner)->get(route('website.index', $p))->assertOk()->assertSee('Test and connect')->assertSee('Disconnect');
    }

    public function test_only_the_owner_connects_tests_or_disconnects(): void
    {
        $p = $this->createProject();
        $this->connectWordPress($p, $this->site($p));
        foreach ([Role::Viewer, Role::Editor, Role::SeoManager] as $role) {
            $u = $this->userWithRole($p, $role);
            $this->actingAs($u)->post(route('website.connect', $p), $this->wordpressForm($p))->assertForbidden();
            $this->actingAs($u)->post(route('website.test', $p))->assertForbidden();
            $this->actingAs($u)->delete(route('website.disconnect', $p))->assertForbidden();
        }
        $this->actingAs($p->owner)->post(route('website.test', $p))->assertRedirect(route('website.index', $p));
        $this->actingAs($p->owner)->get(route('website.index', $p))->assertSee('Connection test passed');
        $this->actingAs($p->owner)->delete(route('website.disconnect', $p))->assertRedirect(route('website.index', $p));
        $this->assertSame(0, Integration::query()->where('project_id', $p->id)->count());
    }

    public function test_outsiders_super_admins_guests_and_unverified_projects_get_nothing(): void
    {
        $p = $this->createProject();
        $a = $this->makeAction($p, S::Approved);
        $stranger = $this->createProject()->owner;
        foreach ([route('website.index', $p), route('website.changes', $p), route('website.changes.show', [$p, $a->id])] as $url) {
            $this->actingAs($stranger)->get($url)->assertNotFound();
            $this->actingAs($this->superAdmin())->get($url)->assertNotFound();
        }
        $this->actingAs($stranger)->post(route('website.changes.rollback', [$p, $a->id]))->assertNotFound();
        auth()->logout();
        $this->get(route('website.index', $p))->assertRedirect('/login');

        $unverified = $this->createProject(verified: false);
        $this->actingAs($unverified->owner)->get(route('website.index', $unverified))->assertForbidden();
        $this->actingAs($unverified->owner)->post(route('website.connect', $unverified), $this->wordpressForm($unverified))->assertForbidden();
    }

    public function test_another_projects_action_is_not_found(): void
    {
        $p = $this->createProject();
        $other = $this->createProject(owner: $p->owner);
        $a = $this->makeAction($other, S::Approved);

        $this->actingAs($p->owner)->get(route('website.changes.show', [$p, $a->id]))->assertNotFound();
        $this->actingAs($p->owner)->post(route('website.changes.preview', [$p, $a->id]))->assertNotFound();
    }

    public function test_owner_connects_wordpress_and_the_password_is_encrypted_and_never_shown(): void
    {
        $p = $this->createProject();
        $this->site($p)->install();

        $this->actingAs($p->owner)->post(route('website.connect', $p), $this->wordpressForm($p))->assertRedirect(route('website.index', $p));

        $i = Integration::query()->where('project_id', $p->id)->sole();
        $this->assertSame(['wordpress', 'connected', 'yoast'], [$i->provider->value, $i->status->value, $i->meta['plugin']]);
        $this->assertSame(FakeWordPressSite::PASSWORD, $i->credentials['password']);
        $raw = (string) DB::table('integrations')->where('id', $i->id)->value('credentials');
        $this->assertStringNotContainsString('abcd', $raw);
        $this->actingAs($p->owner)->get(route('website.index', $p))->assertOk()->assertSee('Connection test passed')->assertDontSee(FakeWordPressSite::PASSWORD);
        $this->assertDatabaseHas('audit_logs', ['event' => 'website.connected', 'project_id' => $p->id]);
        $this->assertDatabaseMissing('audit_logs', ['new_values' => json_encode(['password' => FakeWordPressSite::PASSWORD])]);
    }

    public function test_the_address_must_be_https_on_the_verified_domain_and_inputs_are_validated(): void
    {
        $p = $this->createProject();
        $o = $p->owner;
        $this->actingAs($o)->post(route('website.connect', $p), $this->wordpressForm($p, ['address' => 'https://evil.test']))->assertSessionHasErrors('address');
        $this->actingAs($o)->post(route('website.connect', $p), $this->wordpressForm($p, ['address' => 'http://'.$p->domain]))->assertSessionHasErrors('address');
        $this->actingAs($o)->post(route('website.connect', $p), $this->wordpressForm($p, ['provider' => 'ftp']))->assertSessionHasErrors('provider');
        $this->actingAs($o)->post(route('website.connect', $p), ['provider' => 'wordpress', 'address' => 'https://'.$p->domain])->assertSessionHasErrors(['username', 'password']);
        $this->actingAs($o)->post(route('website.connect', $p), ['provider' => 'custom_api', 'address' => 'https://'.$p->domain.'/api', 'token' => 'short'])->assertSessionHasErrors('token');
        $this->assertSame(0, Integration::query()->count());
    }

    public function test_a_failed_connection_test_stores_nothing_and_explains_why(): void
    {
        $p = $this->createProject();
        $this->site($p)->install();

        $this->actingAs($p->owner)->from(route('website.index', $p))->post(route('website.connect', $p), $this->wordpressForm($p, ['password' => 'wrong']))->assertRedirect(route('website.index', $p));

        $this->assertSame(0, Integration::query()->count());
        $this->actingAs($p->owner)->get(route('website.index', $p))->assertSee('Connection test failed')->assertSee('Application Password');
        $this->assertDatabaseHas('audit_logs', ['event' => 'website.connection_failed']);
    }

    public function test_preview_is_for_editors_and_above_and_writes_nothing(): void
    {
        $p = $this->createProject();
        $site = $this->connectWordPress($p, $this->site($p));
        $a = $this->makeAction($p, S::Approved);

        $this->actingAs($this->userWithRole($p, Role::Viewer))->post(route('website.changes.preview', [$p, $a->id]))->assertForbidden();
        $this->actingAs($this->userWithRole($p, Role::Editor))->post(route('website.changes.preview', [$p, $a->id]))->assertOk()
            ->assertSee('Old title')->assertSee('New title for A')->assertSee('Nothing was changed');
        $this->assertSame([], $site->writes);
    }

    public function test_approve_and_run_in_the_action_center_applies_the_change_and_the_log_shows_it(): void
    {
        $p = $this->createProject();
        $site = $this->connectWordPress($p, $this->site($p));
        $a = $this->makeAction($p, S::PendingApproval);

        $this->actingAs($p->owner)->postJson(route('actions.approve', [$p, $a->id]), ['run' => true])->assertOk();
        ExecuteActionJob::dispatchSync($a->id);

        $this->assertSame(S::Completed, $a->fresh()->status);
        $this->assertSame('New title for A', $site->items[10]['seo']['title']);
        $this->actingAs($p->owner)->get(route('website.changes.show', [$p, $a->id]))->assertOk()->assertSee('Written')->assertSee('Old title')->assertSee('Roll back');
    }

    public function test_rollback_roles_force_and_preconditions(): void
    {
        $p = $this->createProject();
        $site = $this->connectWordPress($p, $this->site($p));
        $a = $this->makeAction($p, S::Approved);
        $this->actingAs($p->owner)->post(route('website.changes.rollback', [$p, $a->id]))->assertSessionHas('error');
        ExecuteActionJob::dispatchSync($a->id);

        $manager = $this->userWithRole($p, Role::SeoManager);
        $this->actingAs($this->userWithRole($p, Role::Editor))->post(route('website.changes.rollback', [$p, $a->id]))->assertForbidden();
        $this->actingAs($manager)->post(route('website.changes.rollback', [$p, $a->id]), ['force' => 1])->assertForbidden();

        $site->items[10]['seo']['title'] = 'Edited by hand';
        $this->actingAs($manager)->post(route('website.changes.rollback', [$p, $a->id]))->assertRedirect(route('website.changes.show', [$p, $a->id]));
        $this->assertNull($a->fresh()->rolled_back_at);
        $this->actingAs($p->owner)->post(route('website.changes.rollback', [$p, $a->id]), ['force' => 1])->assertRedirect();
        $this->assertNotNull($a->fresh()->rolled_back_at);
        $this->assertSame('Old title', $site->items[10]['seo']['title']);
    }

    public function test_the_sidebar_links_the_website_section(): void
    {
        $p = $this->createProject();

        $this->actingAs($p->owner)->get(route('projects.show', $p))->assertOk()->assertSee(route('website.index', $p), false);
        $this->actingAs($p->owner)->get(route('website.overview'))->assertRedirect(route('website.index', $p));
    }

    public function test_the_changes_page_explains_why_an_action_waits(): void
    {
        $p = $this->createProject();
        $a = $this->makeAction($p, S::Approved);

        $this->actingAs($p->owner)->get(route('website.changes', $p))->assertOk()->assertSee('No website connected')->assertSee($a->title)->assertSee('Connect a website integration');
    }
}
