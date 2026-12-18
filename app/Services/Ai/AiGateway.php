<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\LlmClient;
use App\Models\AiRequest;
use App\Models\Project;
use Illuminate\Support\Carbon;

/**
 * The only way the application talks to the language model. Enforces the project's daily request budget, calls the provider-independent
 * client, and writes one metering row per request (purpose, model, tokens, duration, status; never the prompt, the answer or the key).
 */
class AiGateway
{
    private ?AiRequest $last = null;

    public function __construct(private LlmClient $client) {}

    public function client(): LlmClient
    {
        return $this->client;
    }

    /** A provider is configured, the budget is above zero and the project has not switched AI off. */
    public function available(Project $project): bool
    {
        return $this->client->configured() && $this->dailyLimit() > 0 && ($project->settings['ai_enabled'] ?? true) !== false;
    }

    public function dailyLimit(): int
    {
        return max(0, (int) config('seo.ai.daily_request_limit'));
    }

    public function usedToday(Project $project): int
    {
        return AiRequest::query()->where('project_id', $project->id)->where('created_at', '>=', Carbon::today())->count();
    }

    public function remaining(Project $project): int
    {
        return max(0, $this->dailyLimit() - $this->usedToday($project));
    }

    /** @throws LlmException */
    public function ask(Project $project, ?int $userId, string $purpose, LlmRequest $request): LlmResponse
    {
        if (! $this->available($project)) {
            throw new LlmException(LlmException::UNAVAILABLE, 'AI is not available for this project.');
        }
        if ($this->remaining($project) <= 0) {
            throw new LlmException(LlmException::BUDGET, 'The daily AI request limit of this project is used up.');
        }
        $started = microtime(true);
        $row = ['project_id' => $project->id, 'user_id' => $userId, 'purpose' => $purpose, 'provider' => $this->client->provider()];
        try {
            $response = $this->client->complete($request);
        } catch (LlmException $e) {
            $this->last = AiRequest::create($row + ['status' => match ($e->kind) {
                LlmException::TIMEOUT => 'timeout', LlmException::RATE_LIMITED => 'rate_limited', default => 'failed',
            }, 'duration_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => mb_substr($e->getMessage(), 0, 250)]);
            throw $e;
        }
        $this->last = AiRequest::create($row + ['model' => $response->model, 'tokens_in' => $response->tokensIn, 'tokens_out' => $response->tokensOut,
            'status' => 'ok', 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);

        return $response;
    }

    /** The answer of the last request was unusable (failed validation): record it, so the usage page shows it. */
    public function markInvalid(string $reason): void
    {
        $this->last?->update(['status' => 'invalid', 'error' => mb_substr($reason, 0, 250)]);
    }
}
