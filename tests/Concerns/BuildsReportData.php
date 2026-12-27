<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Crawl;
use App\Models\Project;
use App\Services\Reports\ReportBuilder;
use Illuminate\Support\Facades\DB;

/** Module 12 test data: a verified project with an audited crawl, open issues and 56 days of Search Console rows. Needs CreatesProjects, BuildsMonitoringData, BuildsGoogleData. */
trait BuildsReportData
{
    /** @return array{0: Project, 1: Crawl} */
    protected function reportProject(?string $domainSuffix = null): array
    {
        $project = $this->createProject();
        $crawl = $this->analysedCrawl($project, 72);
        $crawl->forceFill(['pages_crawled' => 3])->save();
        foreach ([['/', 200], ['/about', 200], ['/gone', 404]] as [$path, $status]) {
            $this->crawledPage($crawl, $path, $status);
        }
        $this->issue($project, $crawl, 'SITEMAP_MISSING', 'technical', 'high');
        $this->issue($project, $crawl, 'TITLE_MISSING', 'on_page', 'critical', 'a');
        $this->issue($project, $crawl, 'TITLE_MISSING', 'on_page', 'critical', 'b');

        $rows = [];
        for ($d = 56; $d >= 1; $d--) {
            $rows[] = $this->searchRow($this->day($d), 'blue widgets', $project->base_url.'/', 10 + $d % 5, 200, 6.5);
            $rows[] = $this->searchRow($this->day($d), 'widget price', $project->base_url.'/about', 3, 150, 11.0);
        }
        $this->insertSearch($project, $rows);

        return [$project, $crawl];
    }

    protected function issue(Project $project, Crawl $crawl, string $rule, string $group, string $severity, string $salt = ''): void
    {
        DB::table('issues')->insert(['crawl_id' => $crawl->id, 'project_id' => $project->id, 'rule_code' => $rule, 'group' => $group, 'severity' => $severity,
            'status' => 'open', 'fingerprint' => sha1($rule.$salt.$crawl->id), 'evidence' => '{"url":"x"}', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, mixed> */
    protected function reportPayload(array $over = []): array
    {
        return $over + ['title' => 'Monthly SEO report', 'period_start' => $this->day(28), 'period_end' => $this->day(1), 'sections' => ReportBuilder::keys(), 'notes' => 'For the board meeting.'];
    }
}
