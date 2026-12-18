<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Keyword;
use App\Models\KeywordIntentLabel;
use App\Models\Project;
use App\Services\Content\IntentClassifier;

/**
 * Search-intent labelling with AI (guide M8.9). Keeps the rule-based label of Module 6 next to the model's label; the person has the final say.
 * Without a provider only the rule-based labels are listed. The model is asked in batches and only for keywords it has not labelled yet.
 */
class IntentLabeler
{
    private const LIMIT = 60;

    public function __construct(private IntentClassifier $rules, private AiGateway $gateway, private PromptBuilder $prompts, private ResponseValidator $validator) {}

    /** @return int keywords the model labelled in this run */
    public function run(Project $project, ?int $userId = null): int
    {
        $keywords = Keyword::query()->where('project_id', $project->id)->where('is_tracked', true)->orderByDesc('current_impressions')->orderBy('id')->limit(self::LIMIT)->get();
        $ctx = IntentClassifier::contextFor($project);
        $labels = KeywordIntentLabel::query()->where('project_id', $project->id)->whereIn('keyword_id', $keywords->pluck('id'))->get()->keyBy('keyword_id')->all();
        foreach ($keywords as $k) {
            $had = isset($labels[$k->id]) ? $labels[$k->id] : null;
            // A manual override replaced the keyword's intent: the rule-based label is then the one stored here before, or a fresh rule run.
            $rule = $k->intent_manual ? ($had !== null ? $had->rule_intent : $this->rules->classify($k->keyword, $ctx)?->value) : ($k->intent ?: $this->rules->classify($k->keyword, $ctx)?->value);
            $labels[$k->id] = KeywordIntentLabel::updateOrCreate(['keyword_id' => $k->id], ['project_id' => $project->id, 'rule_intent' => $rule] + ($had === null ? ['status' => 'pending'] : []));
        }
        if (! $this->gateway->available($project)) {
            return 0;
        }
        $todo = $keywords->filter(fn (Keyword $k) => $labels[$k->id]->ai_intent === null)->take((int) config('seo.ai.intent_batch'))->values();
        if ($todo->isEmpty()) {
            return 0;
        }
        $names = $todo->pluck('keyword')->all();
        try {
            $response = $this->gateway->ask($project, $userId, 'classify_intent', $this->prompts->intents($project, $names, ['rule_labels' => $todo->mapWithKeys(fn (Keyword $k) => [$k->keyword => $labels[$k->id]->rule_intent ?? 'unclear'])->all()]));
        } catch (LlmException) {
            return 0;       // the rule-based labels stay; nothing to roll back
        }
        $result = $this->validator->intents($this->validator->decode($response->text), $names);
        if ($result === []) {
            $this->gateway->markInvalid('No usable intent label in the answer.');
        }
        $n = 0;
        foreach ($todo as $k) {
            $r = $result[mb_strtolower(trim($k->keyword))] ?? null;
            if ($r === null) {
                continue;
            }
            $label = $labels[$k->id];
            $agree = $label->rule_intent === $r['intent'] && $r['confidence'] >= 80 && $label->final_intent === null;
            $label->update(['ai_intent' => $r['intent'], 'confidence' => $r['confidence'], 'reason' => $r['reason'] ?: null]
                + ($agree ? ['final_intent' => $r['intent'], 'status' => 'confirmed'] : []));
            $n++;
        }

        return $n;
    }

    /** The person's final choice (null clears it). Updates the keyword like the manual override of Module 6. */
    public function choose(KeywordIntentLabel $label, ?string $intent): void
    {
        $label->update(['final_intent' => $intent, 'status' => $intent === null ? 'pending' : ($intent === $label->ai_intent ? 'confirmed' : 'overridden')]);
        $keyword = $label->keyword;
        if ($intent !== null) {
            $keyword->forceFill(['intent' => $intent, 'intent_manual' => true])->save();
        } else {
            $keyword->forceFill(['intent' => $label->rule_intent, 'intent_manual' => false])->save();
        }
    }
}
