<?php

declare(strict_types=1);

namespace App\Services\Keywords;

use App\Models\Project;

/** The whole Module 6 pipeline for one project, in order: keywords from search data, figures, ranking history, opportunities. Idempotent. */
class RefreshKeywordsService
{
    public function __construct(private KeywordSyncService $keywords, private RankingSnapshotService $snapshots, private OpportunityService $opportunities) {}

    /** @return array{created: int, updated: int, snapshots: int, opportunities: int} */
    public function run(Project $project): array
    {
        $sync = $this->keywords->sync($project);

        return $sync + ['snapshots' => $this->snapshots->snapshotProject($project), 'opportunities' => $this->opportunities->detect($project)];
    }
}
