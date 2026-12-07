<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Contracts\HttpFetcher;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use App\Services\Audit\CrawlContext;
use App\Services\Audit\IssueData;
use App\Services\Audit\Rule;
use Illuminate\Support\Facades\DB;

/** Builds crawls and pages directly in the database, so a rule can be tested on exactly the data it needs. */
trait BuildsAuditData
{
    private ?Project $defaultAuditProject = null;

    protected function auditProject(array $attributes = []): Project
    {
        return Project::factory()->verified()->create($attributes + ['domain' => 'audit-site.test', 'base_url' => 'https://audit-site.test']);
    }

    /** One verified project per test (a domain can be verified by one project only). */
    protected function defaultAuditProject(): Project
    {
        return $this->defaultAuditProject ??= $this->auditProject();
    }

    protected function completedCrawl(?Project $project = null, array $attributes = []): Crawl
    {
        $project ??= $this->defaultAuditProject();

        return Crawl::factory()->forProject($project)->completedCrawl()->create($attributes + ['site_facts' => ['robots' => 'found', 'sitemap_checked' => true, 'sitemap_urls' => 3]]);
    }

    /** A page of the crawl at $path (relative to the project's base URL). */
    protected function addPage(Crawl $crawl, string $path, array $attributes = []): Page
    {
        $url = rtrim($crawl->project->base_url, '/').$path;

        return Page::factory()->forCrawl($crawl)->withUrl($url)->create($attributes + ['content_type' => 'text/html; charset=utf-8']);
    }

    protected function addLink(Page $from, Page|string $to, bool $internal = true, bool $tracking = false): void
    {
        $url = $to instanceof Page ? $to->url : $to;
        DB::table('page_links')->insert([
            'crawl_id' => $from->crawl_id, 'from_page_id' => $from->id, 'to_url' => $url, 'to_url_hash' => sha1($url),
            'to_page_id' => $to instanceof Page ? $to->id : null, 'is_internal' => $internal, 'anchor_text' => 'link', 'is_nofollow' => false,
            'had_tracking_params' => $tracking,
        ]);
    }

    /**
     * @param  class-string<Rule>  $ruleClass
     * @param  array<string, int|float>  $thresholds
     * @return list<IssueData>
     */
    protected function evaluate(string $ruleClass, Crawl $crawl, array $thresholds = []): array
    {
        $ctx = new CrawlContext($crawl, $crawl->project, $thresholds + CrawlContext::thresholdsFor($crawl->project), app(HttpFetcher::class));

        return iterator_to_array(app($ruleClass)->evaluate($ctx), false);
    }

    /** @param list<IssueData> $issues  @return list<string> paths of the pages (relative to the base URL) */
    protected function paths(array $issues, Crawl $crawl): array
    {
        $paths = array_map(fn (IssueData $i) => str_replace(rtrim($crawl->project->base_url, '/'), '', (string) ($i->evidence['url'] ?? '')), $issues);
        sort($paths);

        return $paths;
    }
}
