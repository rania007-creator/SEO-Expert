<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesProjects;
use Tests\Feature\Actions\ActionCenterHttpTest;
use Tests\Feature\Audit\AuditAuthorizationMatrixTest;
use Tests\Feature\Competitors\CompetitorsHttpTest;
use Tests\Feature\Crawler\CrawlAuthorizationMatrixTest;
use Tests\Feature\Execution\WebsiteHttpTest;
use Tests\Feature\Google\GoogleConnectionTest;
use Tests\Feature\Keywords\KeywordsHttpTest;
use Tests\Feature\Monitoring\MonitoringHttpTest;
use Tests\Feature\OnPage\OnPageAuthorizationMatrixTest;
use Tests\Feature\Recommendations\RecommendationsHttpTest;
use Tests\Feature\Reports\ReportsHttpTest;
use Tests\TestCase;

/**
 * TC-04 / TC-20: every project route x every actor, exact status codes.
 * Actors: owner, seo_manager, editor, viewer, non_member, guest, super_admin (not a member).
 */
class AuthorizationMatrixTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    /** route key => [method, allowed statuses by actor] */
    private const MATRIX = [
        'show' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'edit' => ['GET', ['owner' => 200, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'update' => ['PATCH', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'destroy' => ['DELETE', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'team' => ['GET', ['owner' => 200, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'invite' => ['POST', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'resend' => ['POST', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'revoke' => ['DELETE', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'role' => ['PATCH', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'remove' => ['DELETE', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'google' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'keywords' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'competitors' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'recommendations' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'actions' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'seo-dashboard' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'reports' => ['GET', ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'leave' => ['POST', ['owner' => 302, 'seo_manager' => 302, 'editor' => 302, 'viewer' => 302, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function cases(): array
    {
        $cases = [];
        foreach (self::MATRIX as $route => [, $statuses]) {
            foreach (array_keys($statuses) as $actor) {
                $cases["$route as $actor"] = [$route, $actor];
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    public function test_route_status_per_actor(string $route, string $actor): void
    {
        Mail::fake();
        $project = $this->createProject();
        $target = $this->userWithRole($project, Role::Viewer); // a member the routes can act on
        $membership = ProjectUser::where('user_id', $target->id)->first();
        $invitation = ProjectInvitation::create([
            'project_id' => $project->id, 'email' => 'inv@example.com', 'role' => 'viewer',
            'token_hash' => hash('sha256', 'matrix'), 'expires_at' => now()->addDay(),
        ]);

        [$method, $expected] = self::MATRIX[$route];
        $base = "/projects/{$project->id}";
        [$uri, $payload] = match ($route) {
            'show' => [$base, []],
            'edit' => ["$base/settings", []],
            'update' => ["$base/settings", ['name' => 'N', 'website' => $project->base_url, 'business_type' => 'blog']],
            'destroy' => [$base, ['confirm_name' => $project->name]],
            'team' => ["$base/team", []],
            'invite' => ["$base/team/invitations", ['email' => 'new@example.com', 'role' => 'editor']],
            'resend' => ["$base/team/invitations/{$invitation->id}/resend", []],
            'revoke' => ["$base/team/invitations/{$invitation->id}", []],
            'role' => ["$base/team/members/{$membership->id}", ['role' => 'editor']],
            'remove' => ["$base/team/members/{$membership->id}", []],
            'leave' => ["$base/leave", []],
            'google' => ["$base/google", []],
            'keywords' => ["$base/keywords", []],
            'competitors' => ["$base/competitors", []],
            'recommendations' => ["$base/recommendations", []],
            'actions' => ["$base/actions", []],
            'seo-dashboard' => ["$base/seo-dashboard", []],
            'reports' => ["$base/reports", []],
        };

        $user = match ($actor) {
            'owner' => $project->owner,
            'seo_manager' => $this->userWithRole($project, Role::SeoManager),
            'editor' => $this->userWithRole($project, Role::Editor),
            'viewer' => $this->userWithRole($project, Role::Viewer),
            'non_member' => User::factory()->create(),
            'super_admin' => $this->superAdmin(),
            'guest' => null,
        };

        $request = $user ? $this->actingAs($user) : $this;
        $response = $request->call($method, $uri, $payload);

        $response->assertStatus($expected[$actor]);
        if ($actor === 'guest') {
            $response->assertRedirect('/login');
        }
    }

    public function test_matrix_covers_every_project_scoped_route(): void
    {
        $covered = ['projects.show', 'projects.edit', 'projects.update', 'projects.destroy', 'projects.team', 'projects.team.invite',
            'projects.team.resend', 'projects.team.revoke', 'projects.team.role', 'projects.team.remove', 'projects.leave',
            'google.index', 'keywords.index', 'competitors.index', 'recommendations.index', 'actions.index', 'seo-dashboard.index', 'reports.index']; // Module 5 (page), 6, 7, 8, 9 and 12
        // Module 2 routes are covered by tests/Feature/Crawler/CrawlAuthorizationMatrixTest.php.
        $covered = array_merge($covered, CrawlAuthorizationMatrixTest::ROUTE_NAMES);
        // Module 6: the JSON/CSV endpoints and the write routes are covered role by role in tests/Feature/Keywords/KeywordsHttpTest.php.
        $covered = array_merge($covered, KeywordsHttpTest::ROUTE_NAMES);
        // Module 7: the JSON/CSV endpoints and the write routes are covered role by role in tests/Feature/Competitors/CompetitorsHttpTest.php.
        $covered = array_merge($covered, CompetitorsHttpTest::ROUTE_NAMES);
        // Module 8: the JSON/CSV endpoints and the write routes are covered role by role in tests/Feature/Recommendations/RecommendationsHttpTest.php.
        $covered = array_merge($covered, RecommendationsHttpTest::ROUTE_NAMES);
        // Module 9: the JSON/CSV endpoints and every decision route are covered role by role in tests/Feature/Actions/ActionCenterHttpTest.php.
        $covered = array_merge($covered, ActionCenterHttpTest::ROUTE_NAMES);
        // Module 3 routes are covered by tests/Feature/Audit/AuditAuthorizationMatrixTest.php.
        $covered = array_merge($covered, AuditAuthorizationMatrixTest::ROUTE_NAMES);
        // Module 4 routes are covered by tests/Feature/OnPage/OnPageAuthorizationMatrixTest.php.
        $covered = array_merge($covered, OnPageAuthorizationMatrixTest::ROUTE_NAMES);
        // Module 5 routes (besides google.index above) are covered by tests/Feature/Google/GoogleConnectionTest.php.
        $covered = array_merge($covered, GoogleConnectionTest::ROUTE_NAMES);
        // Module 10 routes are covered role by role in tests/Feature/Execution/WebsiteHttpTest.php.
        $covered = array_merge($covered, WebsiteHttpTest::ROUTE_NAMES);
        // Module 11 routes are covered role by role in tests/Feature/Monitoring/MonitoringHttpTest.php.
        $covered = array_merge($covered, MonitoringHttpTest::ROUTE_NAMES);
        // Module 12 routes (besides seo-dashboard.index and reports.index above) are covered role by role in tests/Feature/Reports/ReportsHttpTest.php.
        $covered = array_merge($covered, ReportsHttpTest::ROUTE_NAMES);

        $scoped = collect(app('router')->getRoutes()->getRoutesByName())
            ->filter(fn ($route) => str_contains($route->uri(), '{project}'))
            ->keys()->all();

        $this->assertEqualsCanonicalizing($covered, $scoped, 'a new project route needs a row in the authorization matrix');
    }

    public function test_dashboard_and_project_list_are_for_authenticated_verified_users_only(): void
    {
        $this->get('/projects')->assertRedirect('/login');
        $this->get('/projects/create')->assertRedirect('/login');
        $this->post('/projects', [])->assertRedirect('/login');
        $this->actingAs(User::factory()->unverified()->create())->get('/projects/create')->assertRedirect('/verify-email');
        $this->actingAs(User::factory()->create())->get('/projects/create')->assertOk();
    }

    public function test_project_verified_middleware_blocks_unverified_projects_with_friendly_page(): void
    {
        Route::middleware(['web', 'auth', 'project.member', 'project.verified'])
            ->get('/projects/{project}/needs-verification', fn (Project $project) => 'ok');

        $unverified = $this->createProject(verified: false);
        $verified = $this->createProject();

        $this->actingAs($unverified->owner)->get("/projects/{$unverified->id}/needs-verification")
            ->assertForbidden()->assertSee('only available for verified websites');
        $this->actingAs($verified->owner)->get("/projects/{$verified->id}/needs-verification")->assertOk();
    }

    public function test_lost_verification_status_blocks_verified_features(): void
    {
        Route::middleware(['web', 'auth', 'project.member', 'project.verified'])
            ->get('/projects/{project}/needs-verification', fn (Project $project) => 'ok');
        $project = $this->createProject();
        $project->forceFill(['status' => 'unverified'])->save();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/needs-verification")->assertForbidden();
    }
}
