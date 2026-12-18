<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Events\RecommendationCreated;
use App\Models\Project;
use App\Models\Recommendation;

/**
 * The recommendation pipeline (guide M8.5): for each subject build facts, ask the model, validate, retry with the rejection reasons, and
 * fall back to the rule-based text when the model is unavailable or keeps failing, so a user is never left without advice. Priority, impact
 * and effort come from the data (never from the model). One recommendation per subject: running again never duplicates.
 */
class RecommendationService
{
    public function __construct(private RecommendationSubjects $subjects, private PromptBuilder $prompts, private ResponseValidator $validator, private AiGateway $gateway) {}

    /**
     * @param  string|null  $onlyHash  regenerate one subject
     * @param  bool  $replace  overwrite an existing recommendation of that subject (only with $onlyHash)
     * @param  array<string, mixed>|null  $only  one prepared subject (from RecommendationSubjects::forSource) instead of the whole project
     * @return array{created: int, ai: int, fallback: int, skipped: int, remaining: int, notice: string|null}
     */
    public function run(Project $project, ?int $userId = null, ?string $onlyHash = null, bool $replace = false, ?array $only = null): array
    {
        $existing = Recommendation::query()->where('project_id', $project->id)->pluck('id', 'subject_hash')->all();
        $todo = [];
        $skipped = 0;
        // `$only`: one prepared subject (a Keywords / Competitors "Create recommendation" button), written by this same pipeline.
        foreach ($only !== null ? [$only] : $this->subjects->all($project) as $s) {
            if ($onlyHash !== null && $s['hash'] !== $onlyHash) {
                continue;
            }
            if (isset($existing[$s['hash']]) && ! ($replace && $onlyHash !== null)) {
                $skipped++;

                continue;
            }
            $todo[] = $s;
        }
        $limit = $onlyHash !== null ? 1 : max(1, (int) config('seo.ai.max_groups_per_run'));
        $batch = array_slice($todo, 0, $limit);
        $out = ['created' => 0, 'ai' => 0, 'fallback' => 0, 'skipped' => $skipped, 'remaining' => max(0, count($todo) - count($batch)), 'notice' => null];
        $useAi = $this->gateway->available($project);
        if (! $useAi) {
            $out['notice'] = $this->gateway->client()->configured() ? 'AI is switched off or its daily limit is 0: rule-based advice was written instead.' : 'No AI provider is configured: rule-based advice was written instead.';
        }
        foreach ($batch as $s) {
            $fields = null;
            if ($useAi) {
                [$fields, $stop] = $this->askModel($project, $userId, $s);
                if ($stop !== null) {
                    $useAi = false;
                    $out['notice'] = $stop;
                }
            }
            $origin = $fields !== null ? 'ai' : 'rule_fallback';
            $fields ??= $this->fallback($s);
            $row = $fields + [
                'project_id' => $project->id, 'subject_hash' => $s['hash'], 'category' => $s['category'], 'source' => $s['source'], 'origin' => $origin, 'title' => mb_substr($s['title'], 0, 255),
                'url' => $s['url'], 'priority' => $s['priority'], 'impact' => $s['impact'], 'effort' => $s['effort'], 'score' => $s['score'],
                'issue_id' => $s['ids']['issue_id'] ?? null, 'opportunity_id' => $s['ids']['opportunity_id'] ?? null, 'keyword_gap_id' => $s['ids']['keyword_gap_id'] ?? null,
                'content_gap_id' => $s['ids']['content_gap_id'] ?? null, 'page_id' => $s['ids']['page_id'] ?? null,
            ];
            if ($replace && $onlyHash !== null) {
                $rec = Recommendation::query()->where('project_id', $project->id)->where('subject_hash', $s['hash'])->first();
                $rec !== null ? $rec->update($row + ['status' => 'new', 'advice_original' => null, 'edited_by' => null, 'edited_at' => null]) : $rec = Recommendation::create($row);
            } else {
                $rec = Recommendation::updateOrCreate(['project_id' => $project->id, 'subject_hash' => $s['hash']], $row);
            }
            RecommendationCreated::dispatch($rec);   // Module 9 turns it into an Action Center action
            $out['created']++;
            $out[$origin === 'ai' ? 'ai' : 'fallback']++;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array{0: array<string, mixed>|null, 1: string|null} the fields (null: use the fallback) and a notice when AI must not be used for the rest of the run
     */
    private function askModel(Project $project, ?int $userId, array $s): array
    {
        $limits = ['title_max' => 60, 'meta_description_max' => 160, 'plain_text_only' => 'yes'];
        $errors = [];
        $attempts = max(0, (int) config('seo.ai.max_retries')) + 1;
        for ($i = 1; $i <= $attempts; $i++) {
            $request = $this->prompts->recommendation($project, $s['title'], $s['facts'], $limits, $s['allowed'], $errors);
            try {
                $response = $this->gateway->ask($project, $userId, 'recommendation', $request);
            } catch (LlmException $e) {
                // Budget, missing key or a rejected key will not get better within this run; a timeout or rate limit already had its retries.
                $stop = match ($e->kind) {
                    LlmException::BUDGET => 'The daily AI request limit was reached: the rest was written as rule-based advice.',
                    LlmException::AUTH => 'The AI provider rejected the API key: rule-based advice was written instead.',
                    LlmException::UNAVAILABLE => 'AI is not available: rule-based advice was written instead.',
                    LlmException::RATE_LIMITED => 'The AI provider is rate limiting requests: the rest was written as rule-based advice.',
                    LlmException::TIMEOUT, LlmException::SERVER => 'The AI provider did not answer: the rest was written as rule-based advice.',
                    default => null,
                };

                return [null, $stop];
            }
            $check = $this->validator->recommendation($this->validator->decode($response->text), $s['facts'] + ['limits' => $limits], $s['allowed']);
            if ($check['errors'] === []) {
                return [$this->fromModel($check['data'], $i, $request->user), null];
            }
            $errors = $check['errors'];
            $this->gateway->markInvalid(implode(' ', $errors));
        }

        return [null, null];    // validation kept failing: this subject falls back, the next one may still work
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function fromModel(array $d, int $attempt, string $prompt): array
    {
        $action = $d['action_type'];
        $risk = $action === null ? 'low' : (string) (config('seo.actions.risk')[$action] ?? 'high');   // the configured risk map wins over the model
        // The model may only propose; "auto_executable" is never stored from an AI answer (Module 9 decides what may run), and high risk is always manual.
        $level = $risk === 'high' ? 'manual' : ($d['automation_level'] === 'auto_executable' ? 'assisted' : $d['automation_level']);

        return [
            'problem' => $d['problem'], 'why' => $d['impact'], 'recommendation' => $d['recommendation'], 'steps' => $d['steps'],
            'evidence' => array_map(fn ($e) => $e['ref'].': '.$e['value'], $d['evidence']),
            'confidence' => max(0, (int) round($d['confidence'] * 100) - 10 * ($attempt - 1)),
            'action_type' => $action, 'suggested_value' => $d['suggested_value'], 'risk' => $risk, 'automation_level' => $level,
            'validation_errors' => null, 'prompt_hash' => sha1($prompt),
        ];
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private function fallback(array $s): array
    {
        $f = $s['fallback'];
        $conf = (array) config('seo.ai.fallback_confidence');

        return [
            'problem' => $f['problem'], 'why' => $f['why'], 'recommendation' => $f['steps'][0] ?? null, 'steps' => $f['steps'], 'evidence' => $f['evidence'],
            'confidence' => (int) ($conf[$s['kind']] ?? 60), 'action_type' => null, 'suggested_value' => null, 'risk' => 'low', 'automation_level' => 'manual',
            'validation_errors' => null, 'prompt_hash' => null,
        ];
    }
}
