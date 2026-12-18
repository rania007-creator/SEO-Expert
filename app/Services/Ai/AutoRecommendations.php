<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Enums\ProjectStatus;
use App\Jobs\Ai\GenerateRecommendationsJob;
use App\Models\Crawl;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;

/**
 * M8.6: after a crawl has finished AND its audit has completed, queue the one recommendation run (`GenerateRecommendationsJob`, queue "ai")
 * for the project. Nothing here does the work: it only decides whether to queue it, so the crawl finishes at the same speed as before.
 *
 * Skipped when: the crawl or its analysis did not complete (a failed or partial crawl must not produce advice), a newer completed crawl
 * exists (advice always reads the latest crawl), the project is not active and verified, or this crawl was already handled (the guard
 * survives a job retry or a second analysis of the same crawl; a repeated run could not duplicate anyway, because one subject has one
 * recommendation). A failure to queue never reaches the crawl.
 */
class AutoRecommendations
{
    public function __construct(private AuditLogger $audit) {}

    /** @return bool true when a run was queued */
    public function afterAnalysis(Crawl $crawl): bool
    {
        $crawl = $crawl->fresh();
        if ($crawl === null || $crawl->status !== CrawlStatus::Completed || $crawl->analysis_status !== AnalysisStatus::Completed) {
            return false;
        }
        $project = $crawl->project;
        if ($project === null || $project->verified_at === null || $project->status !== ProjectStatus::Active) {
            return false;
        }
        $newer = Crawl::query()->where('project_id', $project->id)->where('status', CrawlStatus::Completed->value)->where('id', '>', $crawl->id)->exists();
        if ($newer) {
            return false;
        }
        $key = 'ai-auto-run:'.$crawl->id;
        if (! Cache::add($key, 1, now()->addDays(30))) {
            return false;   // this crawl was already handled
        }
        try {
            if (! AiRun::active($project->id)) {
                AiRun::set($project->id, 'queued', __('Writing recommendations for the new crawl…'));
            }
            GenerateRecommendationsJob::dispatch($project->id, null);
            $this->audit->logSafely('ai.recommendations_auto_requested', $project, [], ['crawl_id' => $crawl->id], [], null, null);
        } catch (\Throwable $e) {
            Cache::forget($key);
            report($e);

            return false;
        }

        return true;
    }
}
