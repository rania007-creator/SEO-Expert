<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\IntegrationProvider;
use App\Enums\IntegrationStatus;
use App\Models\Competitor;
use App\Models\Crawl;
use App\Models\Integration;
use App\Models\Project;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Keywords\Providers\FakeKeywordDataProvider;
use App\Services\Keywords\Providers\KeywordProviderManager;

/** Competitor websites served by the in-memory fetcher, and our own pages, with hand-countable topics for the Module 7 tests. */
trait BuildsCompetitorData
{
    use BuildsAuditData, BuildsKeywordData, CrawlsFixtureSite;

    /** Laravel runs this for every test class that uses the trait: competitor tests must not depend on CRAWLER_ALLOW_PRIVATE_HOSTS in .env / .env.testing (local QA sets it to true). */
    protected function setUpBuildsCompetitorData(): void
    {
        config(['seo.crawler.allow_private_hosts' => false]);
    }

    /** A competitor row for the project; its site is NOT registered with the fetcher (call serveSite). */
    protected function makeCompetitor(Project $project, string $domain, array $attributes = []): Competitor
    {
        return Competitor::create($attributes + ['project_id' => $project->id, 'domain' => $domain, 'base_url' => 'https://'.$domain, 'name' => ucfirst(explode('.', $domain)[0]), 'source' => 'manual', 'status' => 'active', 'crawl_status' => 'never']);
    }

    /**
     * Registers a site. $pages: path => [title, [h2 headings], paragraph]. The paragraph is repeated so the page has enough words.
     * Every page links to every other page of the site.
     *
     * @param  array<string, array{0: string, 1: list<string>, 2: string}>  $pages
     */
    protected function serveSite(FakeHttpFetcher $fake, string $domain, array $pages, string $robots = "User-agent: *\nAllow: /\n"): void
    {
        $fake->addPage("https://{$domain}/robots.txt", $robots, 200, ['content-type' => 'text/plain']);
        $links = implode('', array_map(fn ($p) => '<a href="'.$p.'">'.$p.'</a> ', array_keys($pages)));
        foreach ($pages as $path => [$title, $h2s, $text]) {
            $body = '<html lang="en"><head><title>'.htmlspecialchars($title).'</title><meta name="description" content="'.htmlspecialchars($title).'"></head><body><h1>'.htmlspecialchars($title).'</h1>'
                .implode('', array_map(fn ($h) => '<h2>'.htmlspecialchars($h).'</h2>', $h2s)).'<p>'.str_repeat($text.' ', 6).'</p>'.$links.'</body></html>';
            $fake->addPage("https://{$domain}{$path}", $body);
        }
    }

    /** Two competitor sites that share two topics (trail shoe grip, marathon training) and each have one extra page. @return array{0: string, 1: string} */
    protected function serveCompetitorSites(FakeHttpFetcher $fake): array
    {
        $grip = 'Trail shoe grip depends on lug depth, rubber compound and the terrain you run on. Deep lugs bite into mud while softer rubber holds wet rock, so trail shoe grip is the first thing to check.';
        $marathon = 'A marathon training plan builds the long run each week, adds easy mileage, and finishes with taper weeks before race day. Every marathon training plan balances the long run with rest.';
        $this->serveSite($fake, 'alpha-trail.com', [
            '/' => ['AlphaTrail home', [], 'Welcome to the AlphaTrail shop.'],
            '/grip' => ['Trail Shoe Grip Explained | AlphaTrail', ['Lug depth by terrain', 'Rubber compounds', 'Wet rock traction', 'Related posts'], $grip],
            '/marathon-plan' => ['Marathon Training Plan: 16 Weeks | AlphaTrail', ['Taper weeks', 'Long run progression'], $marathon],
            '/pasta' => ['Cooking Pasta Perfectly | AlphaTrail', ['Salt the water'], 'Boil water, salt it well, and cook the pasta until it is just tender before you drain it. Fresh pasta cooks faster than dried pasta.'],
        ]);
        $this->serveSite($fake, 'beta-run.com', [
            '/' => ['BetaRun home', [], 'Welcome to BetaRun.'],
            '/trail-grip' => ['How Trail Running Shoe Grip Works | BetaRun', ['Lug depth by terrain', 'Mud and snow'], $grip],
            '/marathon' => ['Marathon Training Plan for Beginners | BetaRun', ['Long run progression', 'Taper weeks', 'Fuelling'], $marathon],
        ]);

        return ['alpha-trail.com', 'beta-run.com'];
    }

    /** Our own crawl: a short marathon page and an unrelated hiking page. */
    protected function ourCrawl(Project $project): Crawl
    {
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/blog/marathon-training-plan', [
            'title' => 'Marathon Training Plan', 'headings' => [['level' => 1, 'text' => 'Marathon Training Plan']], 'meta_description' => 'A marathon training plan.',
            'text_excerpt' => 'A marathon training plan for runners.', 'word_count' => 120, 'is_indexable' => true, 'status_code' => 200, 'lang' => 'en',
        ]);
        $this->addPage($crawl, '/guides/hiking-boots', [
            'title' => 'Hiking Boots Guide', 'headings' => [['level' => 1, 'text' => 'Hiking Boots Guide']], 'meta_description' => 'Choosing hiking boots.',
            'text_excerpt' => 'Hiking boots keep your feet dry on the mountain.', 'word_count' => 900, 'is_indexable' => true, 'status_code' => 200, 'lang' => 'en',
        ]);

        return $crawl;
    }

    /** Connects a keyword-data provider (the fake) to the project. */
    protected function connectProvider(Project $project): FakeKeywordDataProvider
    {
        Integration::create(['project_id' => $project->id, 'connected_by' => $project->owner->id, 'provider' => IntegrationProvider::Semrush, 'status' => IntegrationStatus::Connected, 'credentials' => ['api_key' => 'test-key-12345'], 'connected_at' => now()]);

        return app(KeywordProviderManager::class)->fake = new FakeKeywordDataProvider;
    }
}
