<?php

namespace Tests\Feature\Crawler;

use App\Enums\CrawlStatus;
use App\Enums\Role;
use App\Exceptions\CrawlNotAllowedException;
use App\Jobs\Crawler\RunCrawlJob;
use App\Models\AuditLog;
use App\Models\Crawl;
use App\Models\Page;
use App\Services\Crawler\CrawlerService;
use App\Services\Crawler\CrawlStarter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CrawlsFixtureSite;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** M2.12-M2.13: starting, progress, cancel, listing, filtering, CSV export, jobs and commands. */
class CrawlHttpTest extends TestCase
{
    use CrawlsFixtureSite, CreatesProjects, RefreshDatabase;

    public function test_starting_a_crawl_queues_a_job_on_the_crawl_queue_and_audits_it(): void
    {
        Queue::fake();
        $project = $this->fixtureProject();

        $response = $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 20, 'max_depth' => 2, 'include_sitemap' => '1']);

        $crawl = Crawl::sole();
        $response->assertRedirect(route('crawls.show', [$project, $crawl]));
        $this->assertSame(CrawlStatus::Queued, $crawl->status);
        $this->assertSame($project->owner_id, $crawl->started_by);
        $this->assertSame(20, $crawl->config('max_pages'));
        Queue::assertPushedOn('crawl', RunCrawlJob::class, fn ($job) => $job->crawlId === $crawl->id);
        $this->assertSame(1, AuditLog::where('event', 'crawl.started')->where('project_id', $project->id)->count());
    }

    public function test_tc07_a_crawl_cannot_start_for_an_unverified_project_at_job_level_either(): void
    {
        Queue::fake();
        $project = $this->createProject(verified: false);

        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 5, 'max_depth' => 1])->assertForbidden();
        $this->expectException(CrawlNotAllowedException::class);
        app(CrawlStarter::class)->start($project, null, []);
    }

    public function test_a_second_crawl_while_one_is_active_is_refused_with_a_message(): void
    {
        Queue::fake();
        $project = $this->fixtureProject();
        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 5, 'max_depth' => 1]);

        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 5, 'max_depth' => 1])
            ->assertRedirect(route('crawls.index', $project))->assertSessionHas('error');

        $this->assertSame(1, Crawl::count());
        Queue::assertPushed(RunCrawlJob::class, 1);
    }

    public function test_limits_are_validated(): void
    {
        Queue::fake();
        $project = $this->fixtureProject();
        $cap = (int) config('seo.crawler.max_pages');

        foreach ([['max_pages' => 0], ['max_pages' => $cap + 1], ['max_pages' => 'x'], ['max_pages' => 10, 'max_depth' => -1], ['max_pages' => 10, 'max_depth' => 999]] as $bad) {
            $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", $bad + ['max_depth' => 2])->assertSessionHasErrors();
        }
        $this->assertSame(0, Crawl::count());
    }

    public function test_progress_json_shape(): void
    {
        $project = $this->fixtureProject();
        $crawl = Crawl::factory()->forProject($project)->running()->create(['pages_crawled' => 7, 'pages_found' => 20, 'progress_pct' => 35]);

        $this->actingAs($project->owner)->getJson("/projects/{$project->id}/crawls/{$crawl->id}/progress")->assertOk()
            ->assertJson(['status' => 'running', 'finished' => false, 'progress' => 35, 'pages_crawled' => 7, 'pages_found' => 20])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_cancelling_a_queued_crawl_frees_the_lock_immediately(): void
    {
        Queue::fake();
        $project = $this->fixtureProject();
        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 5, 'max_depth' => 1]);
        $crawl = Crawl::sole();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls/{$crawl->id}/cancel")->assertRedirect()->assertSessionHas('success');

        $crawl->refresh();
        $this->assertSame(CrawlStatus::Cancelled, $crawl->status);
        $this->assertNull($crawl->active_project_id);
        $this->assertSame(1, AuditLog::where('event', 'crawl.cancelled')->count());
        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 5, 'max_depth' => 1])->assertRedirect()->assertSessionMissing('error');
    }

    public function test_cancelling_a_finished_crawl_changes_nothing(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project, ['max_pages' => 3]);

        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls/{$crawl->id}/cancel")->assertSessionHas('error');

        $this->assertSame(CrawlStatus::Completed, $crawl->refresh()->status);
    }

    public function test_a_crawl_of_another_project_is_not_reachable_through_this_project(): void
    {
        $mine = $this->fixtureProject();
        $other = $this->createProject(attributes: ['domain' => 'other-one.com', 'base_url' => 'https://other-one.com']);
        $foreign = Crawl::factory()->forProject($other)->completedCrawl()->create();
        $foreignPage = Page::factory()->forCrawl($foreign)->create();
        $own = Crawl::factory()->forProject($mine)->completedCrawl()->create();

        foreach (["/crawls/{$foreign->id}", "/crawls/{$foreign->id}/progress", "/crawls/{$foreign->id}/export", "/crawls/{$foreign->id}/pages/{$foreignPage->id}", "/crawls/{$own->id}/pages/{$foreignPage->id}"] as $path) {
            $this->actingAs($mine->owner)->get("/projects/{$mine->id}$path")->assertNotFound();
        }
        $this->actingAs($mine->owner)->post("/projects/{$mine->id}/crawls/{$foreign->id}/cancel")->assertNotFound();
    }

    public function test_results_are_filtered_sorted_and_paginated(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project);
        $get = fn (string $q) => $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}?$q");

        $get('')->assertOk()->assertSee('/about.html');
        $get('status=4xx')->assertOk()->assertSee('/gone.html')->assertSee('/missing-page.html')->assertDontSee('fixture-site.com/about.html', false);
        $get('q=about')->assertOk()->assertSee('/about.html');
        $get('orphan=yes')->assertOk()->assertSee('/orphan.html');
        $get('sort=hacked;drop&dir=sideways&depth=abc&status=%27')->assertOk();
        $get('page=999')->assertOk();
    }

    public function test_crawled_text_is_escaped_in_the_views(): void
    {
        $project = $this->fixtureProject();
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create();
        $page = Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/x')->create(['title' => '<script>alert(1)</script>', 'meta_description' => '<img src=x onerror=alert(1)>']);

        foreach (["/crawls/{$crawl->id}", "/crawls/{$crawl->id}/pages/{$page->id}"] as $path) {
            $html = $this->actingAs($project->owner)->get("/projects/{$project->id}$path")->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
            $this->assertStringNotContainsString('<img src=x onerror', $html);
        }
    }

    public function test_csv_export_content_and_formula_injection_guard(): void
    {
        $project = $this->fixtureProject();
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create();
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/a')->create(['title' => '=HYPERLINK("http://evil","x")', 'status_code' => 200]);
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/b')->create(['title' => 'Plain, with "quotes"', 'status_code' => 404]);

        $response = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/export");

        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFURL,\"Status Code\"", $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(", $csv);
        $this->assertStringContainsString('"Plain, with ""quotes"""', $csv);
        $this->assertCount(3, array_filter(explode("\r\n", $csv)));
    }

    public function test_a_viewer_can_read_results_but_not_start_or_cancel(): void
    {
        Queue::fake();
        $project = $this->fixtureProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}/crawls")->assertOk()->assertDontSee('Start crawl');
        $this->actingAs($viewer)->post("/projects/{$project->id}/crawls", ['max_pages' => 5, 'max_depth' => 1])->assertForbidden();
    }

    public function test_unverified_projects_can_still_view_old_results_and_see_the_reason(): void
    {
        $project = $this->createProject(verified: false);

        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->assertOk()->assertSee('verif', false);
    }

    // ---- job ---------------------------------------------------------------------------------------------

    public function test_the_job_runs_the_crawl(): void
    {
        $project = $this->fixtureProject();
        Queue::fake();
        $crawl = app(CrawlStarter::class)->start($project, null, ['max_pages' => 4, 'max_depth' => 2]);

        (new RunCrawlJob($crawl->id))->handle(app(CrawlerService::class));

        $this->assertSame(CrawlStatus::Completed, $crawl->refresh()->status);
    }

    public function test_a_job_for_a_deleted_crawl_is_a_no_op(): void
    {
        (new RunCrawlJob(999999))->handle(app(CrawlerService::class));
        $this->assertTrue(true);
    }

    public function test_when_the_job_finally_fails_the_crawl_shows_a_safe_reason_and_the_lock_is_freed(): void
    {
        $project = $this->fixtureProject();
        Queue::fake();
        $crawl = app(CrawlStarter::class)->start($project, null, []);

        (new RunCrawlJob($crawl->id))->failed(new \RuntimeException('SQLSTATE[HY000] secret path C:\\app\\x.php'));

        $crawl->refresh();
        $this->assertSame(CrawlStatus::Failed, $crawl->status);
        $this->assertNull($crawl->active_project_id);
        $this->assertStringNotContainsString('SQLSTATE', $crawl->error_message);
        $this->assertStringNotContainsString('secret', $crawl->error_message);
    }

    // ---- commands ----------------------------------------------------------------------------------------

    public function test_scheduled_crawls_start_only_for_due_verified_projects(): void
    {
        Queue::fake();
        $due = $this->fixtureProject('due-site.com');
        $due->update(['settings' => ['auto_recrawl' => 'weekly']]);
        Crawl::factory()->forProject($due)->completedCrawl()->create(['created_at' => now()->subDays(8)]);

        $recent = $this->fixtureProject('recent-site.com');
        $recent->update(['settings' => ['auto_recrawl' => 'weekly']]);
        Crawl::factory()->forProject($recent)->completedCrawl()->create(['created_at' => now()->subDays(2)]);

        $off = $this->fixtureProject('off-site.com');
        $unverified = $this->createProject(verified: false, attributes: ['domain' => 'unv-site.com', 'base_url' => 'https://unv-site.com']);
        $unverified->update(['settings' => ['auto_recrawl' => 'weekly']]);

        $this->artisan('crawl:scheduled')->expectsOutputToContain('Started 1')->assertSuccessful();

        $this->assertSame(1, Crawl::where('project_id', $due->id)->where('status', CrawlStatus::Queued)->count());
        $this->assertSame(0, Crawl::where('project_id', $recent->id)->where('status', CrawlStatus::Queued)->count());
        $this->assertSame(0, Crawl::where('project_id', $off->id)->count());
        $this->assertSame(0, Crawl::where('project_id', $unverified->id)->count());
        $this->assertSame('scheduled', Crawl::where('project_id', $due->id)->latest('id')->first()->trigger->value);
    }

    public function test_scheduled_crawls_do_not_pile_up_when_one_is_running(): void
    {
        Queue::fake();
        $project = $this->fixtureProject();
        $project->update(['settings' => ['auto_recrawl' => 'monthly']]);
        Crawl::factory()->forProject($project)->running()->create(['created_at' => now()->subDays(40)]);

        $this->artisan('crawl:scheduled')->expectsOutputToContain('skipped 1')->assertSuccessful();

        $this->assertSame(1, Crawl::count());
    }

    public function test_prune_archives_old_crawls_but_keeps_the_latest_completed_one(): void
    {
        $project = $this->fixtureProject();
        $old = Crawl::factory()->forProject($project)->completedCrawl()->create(['finished_at' => now()->subDays(200)]);
        $latest = Crawl::factory()->forProject($project)->completedCrawl()->create(['finished_at' => now()->subDays(100)]);
        Page::factory()->forCrawl($old)->count(3)->create();
        Page::factory()->forCrawl($latest)->count(2)->create();

        $this->artisan('crawl:prune --days=30')->expectsOutputToContain('Archived 1')->assertSuccessful();

        $this->assertSame(0, Page::where('crawl_id', $old->id)->count());
        $this->assertNotNull($old->refresh()->archived_at);
        $this->assertSame(2, Page::where('crawl_id', $latest->id)->count());
        $this->assertNull($latest->refresh()->archived_at);
    }
}
