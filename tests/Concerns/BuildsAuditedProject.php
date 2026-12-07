<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Crawl;
use App\Models\Project;
use App\Services\Audit\AuditRunner;

/** A verified project with one audited crawl that contains a few known problems. */
trait BuildsAuditedProject
{
    use BuildsAuditData, CreatesProjects;

    /** @return array{0: Project, 1: Crawl} */
    protected function auditedProject(array $projectAttributes = []): array
    {
        $project = $this->createProject(attributes: $projectAttributes + ['domain' => 'audit-site.test', 'base_url' => 'https://audit-site.test']);
        $crawl = $this->completedCrawl($project);
        $home = $this->addPage($crawl, '/', ['depth' => 0, 'canonical_url' => $project->base_url.'/', 'title' => 'Home']);
        $gone = $this->addPage($crawl, '/gone', ['status_code' => 404, 'title' => 'Gone page']);
        $boom = $this->addPage($crawl, '/boom', ['status_code' => 500]);
        $this->addPage($crawl, '/slow', ['response_time_ms' => 4000, 'canonical_url' => $project->base_url.'/slow']);
        $this->addPage($crawl, '/deep', ['depth' => 6, 'canonical_url' => $project->base_url.'/deep']);
        $this->addLink($home, $gone);
        app(AuditRunner::class)->run($crawl);

        return [$project, $crawl->refresh()];
    }
}
