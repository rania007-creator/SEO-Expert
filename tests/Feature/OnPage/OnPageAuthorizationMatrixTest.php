<?php

namespace Tests\Feature\OnPage;

use App\Enums\Role;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** Module 4 routes x actors with exact statuses (TC-04 style). */
class OnPageAuthorizationMatrixTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    public const ROUTE_NAMES = ['onpage.index', 'onpage.export', 'onpage.export.pdf', 'onpage.show', 'onpage.keyword', 'audit.keywords.update'];

    private const READ = ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    /** setting the keyword of one page: owner, SEO manager and editor */
    private const EDIT = ['owner' => 302, 'seo_manager' => 302, 'editor' => 302, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    /** project keywords: owner and SEO manager */
    private const MANAGE = ['owner' => 302, 'seo_manager' => 302, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    private const MATRIX = [
        'index' => ['GET', self::READ],
        'export' => ['GET', self::READ],
        'export_pdf' => ['GET', self::READ],
        'show' => ['GET', self::READ],
        'keyword' => ['PATCH', self::EDIT],
        'keywords' => ['PATCH', self::MANAGE],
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
        [$project, $crawl] = $this->auditedProject();
        $page = Page::where('crawl_id', $crawl->id)->where('url', 'like', '%/slow')->first();

        [$method, $expected] = self::MATRIX[$route];
        $base = "/projects/{$project->id}/audit";
        [$uri, $payload] = match ($route) {
            'index' => ["$base/onpage?crawl={$crawl->id}", []],
            'export' => ["$base/onpage/export?crawl={$crawl->id}", []],
            'export_pdf' => ["$base/onpage/export/pdf?crawl={$crawl->id}", []],
            'show' => ["$base/crawls/{$crawl->id}/onpage/{$page->id}", []],
            'keyword' => ["$base/crawls/{$crawl->id}/onpage/{$page->id}/keyword", ['keyword' => 'web design']],
            'keywords' => ["$base/keywords", ['keywords' => "web design\nseo audit"]],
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

    public function test_the_on_page_pages_are_blocked_for_an_unverified_project_even_for_the_owner(): void
    {
        $project = $this->createProject(verified: false);

        foreach (['/onpage', '/onpage/export', '/onpage/export/pdf'] as $path) {
            $this->actingAs($project->owner)->get("/projects/{$project->id}/audit$path")->assertForbidden();
        }
        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/keywords", ['keywords' => 'a b'])->assertForbidden();
    }

    public function test_a_viewer_never_changes_anything(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $page = Page::where('crawl_id', $crawl->id)->first();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->patch("/projects/{$project->id}/audit/crawls/{$crawl->id}/onpage/{$page->id}/keyword", ['keyword' => 'x y'])->assertForbidden();
        $this->actingAs($viewer)->patch("/projects/{$project->id}/audit/keywords", ['keywords' => 'x y'])->assertForbidden();

        $this->assertNull($page->fresh()->target_keyword);
        $this->assertNull($project->fresh()->settings);
    }
}
