<?php

namespace Tests\Feature\Audit;

use App\Enums\Role;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** Module 3 routes x actors with exact statuses (TC-04 style). */
class AuditAuthorizationMatrixTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    public const ROUTE_NAMES = ['audit.overview', 'audit.issues', 'audit.rule', 'audit.export', 'audit.export.pdf', 'audit.status', 'audit.notifications.dismiss', 'audit.issues.ignore',
        'audit.issues.reopen', 'audit.rule.bulk', 'audit.analyze', 'audit.settings', 'audit.settings.update'];

    private const READ = ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    private const POST_READ = ['owner' => 302, 'seo_manager' => 302, 'editor' => 302, 'viewer' => 302, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    private const MANAGE = ['owner' => 302, 'seo_manager' => 302, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    private const MANAGE_PAGE = ['owner' => 200, 'seo_manager' => 200, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    private const MATRIX = [
        'overview' => ['GET', self::READ],
        'issues' => ['GET', self::READ],
        'rule' => ['GET', self::READ],
        'export_csv' => ['GET', self::READ],
        'export_json' => ['GET', self::READ],
        'export_pdf' => ['GET', self::READ],
        'status' => ['GET', self::READ],
        'dismiss' => ['POST', self::POST_READ],
        'ignore' => ['POST', self::MANAGE],
        'reopen' => ['POST', self::MANAGE],
        'bulk' => ['POST', self::MANAGE],
        'analyze' => ['POST', self::MANAGE],
        'settings' => ['GET', self::MANAGE_PAGE],
        'settings_update' => ['PATCH', self::MANAGE],
    ];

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
        Queue::fake();
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_4XX')->first();
        $ignored = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_5XX')->first();
        $ignored->forceFill(['status' => 'ignored', 'ignore_reason' => 'known'])->save();

        [$method, $expected] = self::MATRIX[$route];
        $base = "/projects/{$project->id}/audit";
        [$uri, $payload] = match ($route) {
            'overview' => ["$base?crawl={$crawl->id}", []],
            'issues' => ["$base/issues?crawl={$crawl->id}", []],
            'rule' => ["$base/issues/type/HTTP_4XX?crawl={$crawl->id}", []],
            'export_csv' => ["$base/issues/export?crawl={$crawl->id}", []],
            'export_json' => ["$base/issues/export?crawl={$crawl->id}&format=json", []],
            'export_pdf' => ["$base/issues/export/pdf?crawl={$crawl->id}", []],
            'status' => ["$base/crawls/{$crawl->id}/status", []],
            'dismiss' => ["$base/notifications/dismiss", []],
            'ignore' => ["$base/issues/{$issue->id}/ignore", ['reason' => 'accepted by the team']],
            'reopen' => ["$base/issues/{$ignored->id}/reopen", []],
            'bulk' => ["$base/issues/type/HTTP_4XX/bulk?crawl={$crawl->id}", ['action' => 'ignore', 'reason' => 'accepted by the team']],
            'analyze' => ["$base/crawls/{$crawl->id}/analyze", []],
            'settings' => ["$base/settings", []],
            'settings_update' => ["$base/settings", ['deep_page_depth' => 6]],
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

        $response = ($user ? $this->actingAs($user) : $this)->call($method, $uri, $payload);

        $response->assertStatus($expected[$actor]);
        if ($actor === 'guest') {
            $response->assertRedirect('/login');
        }
    }

    public function test_audit_pages_are_blocked_for_an_unverified_project_even_for_the_owner(): void
    {
        $project = $this->createProject(verified: false);

        foreach (['', '/issues', '/issues/type/HTTP_4XX', '/issues/export', '/issues/export/pdf', '/settings'] as $path) {
            $this->actingAs($project->owner)->get("/projects/{$project->id}/audit$path")->assertForbidden();
        }
    }

    public function test_a_viewer_never_changes_anything(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $viewer = $this->userWithRole($project, Role::Viewer);
        $issue = Issue::where('crawl_id', $crawl->id)->first();

        $this->actingAs($viewer)->post("/projects/{$project->id}/audit/issues/{$issue->id}/ignore", ['reason' => 'nope nope'])->assertForbidden();
        $this->actingAs($viewer)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => 3000])->assertForbidden();

        $this->assertSame('open', $issue->fresh()->status->value);
        $this->assertNull($project->fresh()->settings);
    }
}
