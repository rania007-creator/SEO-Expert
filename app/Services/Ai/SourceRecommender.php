<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Jobs\Ai\GenerateRecommendationsJob;
use App\Models\ContentGap;
use App\Models\KeywordGap;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\Recommendation;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * The "Create recommendation" buttons of the Keywords (opportunity) and Competitors (keyword gap, content gap) pages. It does not write
 * advice itself: it finds the project's own source record (another project's id is a 404), checks it is still open, and hands exactly that
 * one subject to the one recommendation pipeline (`RecommendationService`), directly when no model is involved, or through the same
 * `GenerateRecommendationsJob` when a model may be called (a request must not wait for a provider). One subject has one recommendation,
 * so pressing the button twice returns the existing one.
 */
class SourceRecommender
{
    public const KINDS = ['opportunity', 'keyword_gap', 'content_gap'];

    public function __construct(private RecommendationSubjects $subjects, private RecommendationService $recommendations, private AiGateway $gateway) {}

    /**
     * @return array{state: 'exists'|'created'|'queued'|'busy'|'closed', recommendation_id: int|null, message: string, notice: string|null}
     *
     * @throws ModelNotFoundException when the record is not part of the project
     */
    public function create(Project $project, ?int $userId, string $kind, int $id): array
    {
        $model = match ($kind) {
            'opportunity' => Opportunity::class,
            'keyword_gap' => KeywordGap::class,
            default => ContentGap::class,
        };
        $model::query()->where('project_id', $project->id)->findOrFail($id);   // project isolation: a foreign id is a 404

        $subject = $this->subjects->forSource($project, $kind, $id);
        if ($subject === null) {
            return ['state' => 'closed', 'recommendation_id' => null, 'message' => __('This item is dismissed or planned, so no recommendation was created. Reopen it first.'), 'notice' => null];
        }
        $existing = Recommendation::query()->where('project_id', $project->id)->where('subject_hash', $subject['hash'])->first();
        if ($existing !== null) {
            return ['state' => 'exists', 'recommendation_id' => $existing->id, 'message' => __('A recommendation for this item already exists.'), 'notice' => null];
        }
        if ($this->gateway->available($project)) {
            if (AiRun::active($project->id)) {
                return ['state' => 'busy', 'recommendation_id' => null, 'message' => __('A recommendation run is in progress. Try again when it has finished.'), 'notice' => null];
            }
            AiRun::set($project->id, 'queued', __('Waiting for a worker…'));
            GenerateRecommendationsJob::dispatch($project->id, $userId, null, false, ['kind' => $kind, 'id' => $id]);

            return ['state' => 'queued', 'recommendation_id' => null, 'message' => __('The recommendation is being written. It will appear in the AI Assistant shortly.'), 'notice' => null];
        }
        $r = $this->recommendations->run($project, $userId, $subject['hash'], false, $subject);
        $rec = Recommendation::query()->where('project_id', $project->id)->where('subject_hash', $subject['hash'])->first();

        return $rec === null
            ? ['state' => 'closed', 'recommendation_id' => null, 'message' => __('No recommendation could be created for this item.'), 'notice' => $r['notice']]
            : ['state' => 'created', 'recommendation_id' => $rec->id, 'message' => __('Recommendation created.'), 'notice' => $r['notice']];
    }
}
