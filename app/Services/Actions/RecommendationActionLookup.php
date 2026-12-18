<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Contracts\RecommendationActionLookup as Contract;
use App\Models\Action;
use App\Models\Project;

/** Module 9's answer for the AI Assistant: the action (if any) created from each recommendation, with a link that opens it in the Action Center. */
class RecommendationActionLookup implements Contract
{
    public function forRecommendations(Project $project, array $recommendationIds): array
    {
        if ($recommendationIds === []) {
            return [];
        }
        $out = [];
        foreach (Action::query()->where('project_id', $project->id)->whereIn('recommendation_id', $recommendationIds)->orderBy('id')->get(['id', 'status', 'recommendation_id']) as $a) {
            $out[(int) $a->recommendation_id] ??= ['id' => $a->id, 'status' => $a->status->value, 'href' => route('actions.index', $project).'?open='.$a->id];
        }

        return $out;
    }
}
