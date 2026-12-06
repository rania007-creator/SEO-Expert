<?php

namespace Tests\Feature\Crawler;

use App\Enums\CrawlStatus;
use App\Enums\Role;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CrawlsFixtureSite;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 2 routes x actors, with exact statuses (see also AuthorizationMatrixTest for Module 1). */
class CrawlAuthorizationMatrixTest extends TestCase
{
    use CrawlsFixtureSite, CreatesProjects, RefreshDatabase;

    public const ROUTE_NAMES = ['projects.verify', 'crawls.index', 'crawls.store', 'crawls.show', 'crawls.progress', 'crawls.cancel', 'crawls.export', 'crawls.export.pdf', 'crawls.pages.show'];

    private const MEMBERS_READ = ['owner' => 200, 'seo_manager' => 200, 'editor' => 200, 'viewer' => 200, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    private const MANAGE = ['owner' => 302, 'seo_manager' => 302, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404];

    private const MATRIX = [
        'verify' => ['POST', ['owner' => 302, 'seo_manager' => 403, 'editor' => 403, 'viewer' => 403, 'non_member' => 404, 'guest' => 302, 'super_admin' => 404]],
        'index' => ['GET', self::MEMBERS_READ],
        'store' => ['POST', self::MANAGE],
        'show' => ['GET', self::MEMBERS_READ],
        'progress' => ['GET', self::MEMBERS_READ],
        'cancel' => ['POST', self::MANAGE],
        'export' => ['GET', self::MEMBERS_READ],
        'export_pdf' => ['GET', self::MEMBERS_READ],
        'page' => ['GET', self::MEMBERS_READ],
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
        $project = $this->createProject(attributes: ['domain' => 'matrix-site.com', 'base_url' => 'https://matrix-site.com']);
        $this->fake()->addPage('https://matrix-site.com/', '<html><head><title>x</title></head></html>');
        $crawl = Crawl::factory()->forProject($project)->running()->create();
        $page = Page::factory()->forCrawl($crawl)->create();

        [$method, $expected] = self::MATRIX[$route];
        $base = "/projects/{$project->id}";
        [$uri, $payload] = match ($route) {
            'verify' => ["$base/verify", ['method' => 'meta_tag']],
            'index' => ["$base/crawls", []],
            'store' => ["$base/crawls", ['max_pages' => 10, 'max_depth' => 2]],
            'show' => ["$base/crawls/{$crawl->id}", []],
            'progress' => ["$base/crawls/{$crawl->id}/progress", []],
            'cancel' => ["$base/crawls/{$crawl->id}/cancel", []],
            'export' => ["$base/crawls/{$crawl->id}/export", []],
            'export_pdf' => ["$base/crawls/{$crawl->id}/export/pdf", []],
            'page' => ["$base/crawls/{$crawl->id}/pages/{$page->id}", []],
        };
        // A running crawl would block "store"; the matrix checks authorization, so the lock is released first.
        if ($route === 'store') {
            $crawl->update(['status' => CrawlStatus::Completed, 'active_project_id' => null]);
        }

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

    public function test_starting_a_crawl_on_an_unverified_project_is_forbidden_even_for_the_owner(): void
    {
        Queue::fake();
        $project = $this->createProject(verified: false);

        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 10, 'max_depth' => 2])->assertForbidden();

        $this->assertSame(0, Crawl::count());
        Queue::assertNothingPushed();
    }
}
