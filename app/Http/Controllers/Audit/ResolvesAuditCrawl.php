<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Models\Crawl;
use App\Models\Project;
use Illuminate\Http\Request;

/** Which crawl an audit page is about: ?crawl=ID (must belong to the project), otherwise the latest analysed one. */
trait ResolvesAuditCrawl
{
    protected function auditCrawl(Request $request, Project $project): ?Crawl
    {
        $id = $request->query('crawl');
        if ($id !== null && $id !== '') {
            // A crawl of another project (or a bad value) is a 404, like every foreign id.
            abort_unless(ctype_digit((string) $id), 404);

            return $project->crawls()->where('status', CrawlStatus::Completed->value)->findOrFail((int) $id);
        }

        return $project->crawls()->where('status', CrawlStatus::Completed->value)
            ->where('analysis_status', AnalysisStatus::Completed->value)->latest('id')->first()
            ?? $project->crawls()->where('status', CrawlStatus::Completed->value)->latest('id')->first();
    }
}
