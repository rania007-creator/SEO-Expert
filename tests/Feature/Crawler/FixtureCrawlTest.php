<?php

namespace Tests\Feature\Crawler;

use App\Enums\CrawlStatus;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CrawlsFixtureSite;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FixtureSite;
use Tests\TestCase;

/** Module 2 definition of done: the crawl of the fixture site matches the ground truth for every structural fact. */
class FixtureCrawlTest extends TestCase
{
    use CrawlsFixtureSite, CreatesProjects, RefreshDatabase;

    private function path(Page $page): string
    {
        return parse_url($page->url, PHP_URL_PATH).(($q = parse_url($page->url, PHP_URL_QUERY)) ? '?'.$q : '');
    }

    public function test_fr07_crawl_of_the_fixture_site_matches_the_ground_truth(): void
    {
        $truth = FixtureSite::truth()['structure'];
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project);

        $this->assertSame(CrawlStatus::Completed, $crawl->status);
        $this->assertNull($crawl->active_project_id, 'the project lock is released');
        $this->assertSame(100, $crawl->progress_pct);

        $pages = Page::where('crawl_id', $crawl->id)->get()->keyBy(fn (Page $p) => $this->path($p));

        $this->assertCount($truth['pages_total'], $pages, 'stored pages: '.implode(', ', $pages->keys()->all()));
        $this->assertSame($truth['pages_crawled'], $crawl->pages_crawled);
        $this->assertSame($truth['errors_count'], $crawl->errors_count);

        foreach ($truth['depths'] as $path => $depth) {
            $this->assertTrue($pages->has($path), "missing page $path");
            $this->assertSame($depth, $pages[$path]->depth, "depth of $path");
        }
        foreach ($truth['status_codes'] as $path => $status) {
            $this->assertSame($status, $pages[$path]->status_code, "status of $path");
        }
        $this->assertSame($truth['blocked_by_robots'], $pages->filter->blocked_by_robots->keys()->all());
        $this->assertSame($truth['orphans'], $pages->filter->is_orphan->keys()->values()->all());
    }
}
