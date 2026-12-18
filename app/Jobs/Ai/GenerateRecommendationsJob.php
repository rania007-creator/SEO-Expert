<?php

declare(strict_types=1);

namespace App\Jobs\Ai;

use App\Models\Project;
use App\Services\Ai\AiRun;
use App\Services\Ai\IntentLabeler;
use App\Services\Ai\InternalLinkSuggester;
use App\Services\Ai\RecommendationService;
use App\Services\Ai\RecommendationSubjects;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Module 8 background run on the "ai" queue (M8.6): recommendations in chunks of `ai.max_groups_per_run` (the job queues itself again while
 * subjects remain), then internal-link suggestions and intent labels. A problem with one subject never stops the others (the pipeline falls back
 * per subject); the job itself retries only when something unexpected escapes.
 */
class GenerateRecommendationsJob implements ShouldQueue
{
    use Queueable;

    // A job of the same project waits for the running one (release), which must not count as a failure.
    public int $tries = 0;

    public int $maxExceptions = 2;

    public int $timeout = 1800;

    public function __construct(public int $projectId, public ?int $userId = null, public ?string $onlyHash = null, public bool $replace = false, public ?array $source = null)
    {
        $this->onQueue(Queues::AI);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(40);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('ai-run-'.$this->projectId))->releaseAfter(10)->expireAfter(1900)];
    }

    public function handle(RecommendationService $recommendations, InternalLinkSuggester $links, IntentLabeler $intents, RecommendationSubjects $subjects): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null) {
            return;
        }
        // A single source record (a "Create recommendation" button): the same pipeline for exactly that subject, whatever its rank.
        $only = $this->source !== null ? $subjects->forSource($project, (string) $this->source['kind'], (int) $this->source['id']) : null;
        if ($this->source !== null && $only === null) {
            AiRun::set($project->id, 'done', __('Nothing to recommend: the item is no longer open.'));

            return;
        }
        $onlyHash = $only['hash'] ?? $this->onlyHash;
        $created = $ai = $fallback = $skipped = 0;
        $notice = null;
        // Chunks of `ai.max_groups_per_run` subjects, so one huge audit never runs as one giant request series; at most 25 chunks per run.
        for ($chunk = 1; $chunk <= 25; $chunk++) {
            AiRun::set($project->id, 'running', $chunk === 1 ? __('Generating recommendations…') : __(':n written so far…', ['n' => $created]), ['created' => $created, 'ai' => $ai, 'fallback' => $fallback]);
            $r = $recommendations->run($project, $this->userId, $onlyHash, $this->replace, $only);
            $created += $r['created'];
            $ai += $r['ai'];
            $fallback += $r['fallback'];
            $skipped = max($skipped, $r['skipped']);
            $notice ??= $r['notice'];
            if ($onlyHash !== null || $r['remaining'] === 0 || $r['created'] === 0) {
                break;
            }
        }
        $linkCount = $intentCount = 0;
        if ($onlyHash === null) {
            AiRun::set($project->id, 'running', __('Looking for internal links and labelling search intent…'), ['created' => $created, 'ai' => $ai, 'fallback' => $fallback]);
            $linkCount = $links->run($project);
            $intentCount = $intents->run($project, $this->userId);
        }
        $message = $created === 0 && $skipped > 0 ? __('Nothing new to recommend: every finding already has advice.') : __(':n recommendation(s) written (:a by AI, :f rule-based).', ['n' => $created, 'a' => $ai, 'f' => $fallback]);
        AiRun::set($project->id, 'done', trim($message.' '.(string) $notice), ['created' => $created, 'ai' => $ai, 'fallback' => $fallback, 'links' => $linkCount, 'intents' => $intentCount]);
    }

    public function failed(Throwable $e): void
    {
        report($e);
        AiRun::set($this->projectId, 'failed', __('The run failed. Try again in a few minutes.'));
    }
}
