<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Contracts\HttpFetcher;
use App\Enums\CrawlTrigger;
use App\Models\Crawl;
use App\Models\Project;
use App\Services\Crawler\CrawlerService;
use App\Services\Crawler\CrawlStarter;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Crawler\SsrfGuard;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FixtureSite;

/** Crawls the seeded-problem fixture website through the in-memory fetcher. */
trait CrawlsFixtureSite
{
    protected function fake(): FakeHttpFetcher
    {
        return app(FakeHttpFetcher::class);
    }

    /** Replaces the DNS resolver of the guard (and the fake fetcher that uses it) for the rest of the test. */
    protected function resolveHostsTo(array $ips, bool $allowPrivate = false): FakeHttpFetcher
    {
        config(['seo.crawler.allow_private_hosts' => $allowPrivate]);
        $guard = new SsrfGuard(fn () => $ips);
        $fake = new FakeHttpFetcher($guard);
        app()->instance(SsrfGuard::class, $guard);
        app()->instance(HttpFetcher::class, $fake);
        app()->instance(FakeHttpFetcher::class, $fake);

        return $fake;
    }

    /** A verified project whose site is the fixture site, served at https://{domain}. */
    protected function fixtureProject(string $domain = 'fixture-site.com'): Project
    {
        $project = Project::factory()->verified()->create(['domain' => $domain, 'base_url' => 'https://'.$domain]);
        FixtureSite::install($this->fake(), $project->base_url);

        return $project;
    }

    /** Creates a crawl for the project (without running a queue worker) and runs it to the end. */
    protected function crawl(Project $project, array $options = []): Crawl
    {
        Queue::fake();
        $crawl = app(CrawlStarter::class)->start($project, null, $options + ['max_pages' => 100, 'max_depth' => 5, 'include_sitemap' => true], CrawlTrigger::Manual);
        app(CrawlerService::class)->run($crawl);

        return $crawl->refresh();
    }
}
