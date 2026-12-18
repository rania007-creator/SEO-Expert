<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Project;

/**
 * Read-only answer to "which Action Center action was made from this recommendation?". The AI layer only suggests and never touches the
 * execution layer (R11), so it asks through this contract; the Action Center (Module 9) provides the answer. It returns display data only.
 */
interface RecommendationActionLookup
{
    /**
     * @param  list<int>  $recommendationIds
     * @return array<int, array{id: int, status: string, href: string}> keyed by recommendation id; only actions of the project
     */
    public function forRecommendations(Project $project, array $recommendationIds): array;
}
