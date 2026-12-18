<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiRequest;
use App\Models\ContentSuggestion;
use App\Models\Crawl;
use App\Models\InternalLinkSuggestion;
use App\Models\Keyword;
use App\Models\KeywordIntentLabel;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Builds the `$ai` array the AI Assistant screens read (shape in docs/MODULE8_FRONTEND.md). Read only; every query is scoped to the project.
 * Text from crawled pages and from the model is returned as plain text; the views escape it.
 */
class AiExplorer
{
    private const PURPOSES = ['recommendation' => 'Recommendations', 'content_brief' => 'Content assistant', 'classify_intent' => 'Intent labelling'];

    public function __construct(private AiGateway $gateway, private RecommendationLinks $links) {}

    /** @return array<string, mixed> */
    public function page(Project $project, ?User $user): array
    {
        $recs = Recommendation::query()->where('project_id', $project->id)->orderByDesc('score')->orderByDesc('id')->limit(500)->get();
        $links = InternalLinkSuggestion::query()->where('project_id', $project->id)->orderByDesc('relevance')->limit(300)->get();
        $labels = KeywordIntentLabel::query()->where('project_id', $project->id)->with('keyword:id,keyword,current_impressions')->get()
            ->sortByDesc(fn (KeywordIntentLabel $l) => $l->keyword->current_impressions)->take(100)->values();
        $linked = $this->links->for($project, $recs);
        $client = $this->gateway->client();
        $run = AiRun::get($project->id);
        $last = Recommendation::query()->where('project_id', $project->id)->max('updated_at');

        return [
            'meta' => [
                'ai_enabled' => $this->gateway->available($project), 'ai_configured' => $client->configured(), 'provider' => $this->providerName($client->provider()), 'model' => (string) (config('seo.ai.model') ?: ''),
                'limit' => $this->gateway->dailyLimit(), 'used' => $this->gateway->usedToday($project), 'resets' => Carbon::tomorrow()->toDateString(),
                'fallback_count' => $recs->where('origin', 'rule_fallback')->count(), 'last_run' => $last !== null ? Carbon::parse($last)->toDateString() : null,
                'run' => $run, 'running' => AiRun::active($project->id),
                'has_crawl' => Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->exists(),
                'can_manage' => $user?->can('manage', $project) ?? false, 'can_edit' => $user?->can('edit', $project) ?? false,
            ],
            'project' => ['domain' => $project->domain],
            'categories' => ['technical' => 'Technical SEO', 'onpage' => 'On-page', 'content' => 'Content', 'links' => 'Internal links', 'keywords' => 'Keywords'],
            'sources' => ['audit' => 'Site audit', 'onpage' => 'On-page analysis', 'keyword_gap' => 'Keyword gap', 'content_gap' => 'Content gap', 'search_console' => 'Search Console'],
            'priorities' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
            'levels' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'],
            'statuses' => ['new' => 'New', 'accepted' => 'Accepted', 'done' => 'Done', 'dismissed' => 'Dismissed'],
            'intent_labels' => ['informational' => 'Informational', 'commercial' => 'Commercial', 'transactional' => 'Transactional', 'navigational' => 'Navigational', 'local' => 'Local'],
            'recommendations' => $recs->map(fn (Recommendation $r) => [
                'sources' => $linked[$r->id]['sources'] ?? [], 'evidence_items' => $linked[$r->id]['evidence'] ?? [], 'action' => $linked[$r->id]['action'] ?? null,
                'edited' => $r->edited_at !== null, 'edited_at' => $r->edited_at?->format('M j, H:i'), 'original' => $r->advice_original, 'advice' => (string) ($r->recommendation ?? ''),
                'id' => $r->id, 'title' => $r->title, 'category' => $r->category, 'priority' => $r->priority, 'impact' => $r->impact, 'effort' => $r->effort, 'confidence' => $r->confidence,
                'status' => $r->status, 'source' => $r->source, 'url' => $r->url ?: '(site-wide)', 'problem' => $r->problem, 'why' => $r->why, 'steps' => (array) $r->steps, 'evidence' => (array) $r->evidence,
                'ai' => $r->origin === 'ai', 'created' => $r->created_at?->toDateString(), 'action_type' => $r->action_type, 'suggested_value' => $r->suggested_value, 'score' => $r->score,
            ])->all(),
            'links' => $links->map(fn (InternalLinkSuggestion $l) => [
                'id' => $l->id, 'source_url' => $l->source_url, 'source_title' => $l->source_title ?: $l->source_url, 'target_url' => $l->target_url, 'target_title' => $l->target_title ?: $l->target_url,
                'anchor' => $l->anchor, 'reason' => $l->reason, 'relevance' => $l->relevance, 'status' => $l->status, 'needs_insertion' => $l->needs_insertion,
            ])->all(),
            'intents' => $labels->map(fn (KeywordIntentLabel $l) => [
                'id' => $l->id, 'keyword' => (string) $l->keyword?->keyword, 'rule' => $l->rule_intent, 'ai' => $l->ai_intent, 'confidence' => $l->confidence, 'reason' => $l->reason ?: '',
                'status' => $l->status, 'final' => $l->final_intent,
            ])->all(),
            'assistant' => [
                'modes' => ['brief' => 'Content brief'] + ContentModes::MODES, 'content_types' => ContentAssistant::TYPE_LABELS, 'tones' => ContentAssistant::TONE_LABELS,
                'lengths' => ['short' => 'Short (about 800 words)', 'medium' => 'Medium (about 1,500 words)', 'long' => 'Long (about 2,500 words)'],
                'examples' => Keyword::query()->where('project_id', $project->id)->where('is_tracked', true)->orderByDesc('current_impressions')->limit(3)->pluck('keyword')->all(),
            ],
            'history' => ContentSuggestion::query()->where('project_id', $project->id)->where('status', '!=', 'discarded')->orderByDesc('id')->limit(5)->get()
                ->map(fn (ContentSuggestion $c) => ['id' => $c->id, 'keyword' => $c->keyword, 'type' => ContentAssistant::TYPE_LABELS[$c->type] ?? (ContentModes::MODES[$c->type] ?? $c->type), 'at' => $c->created_at?->format('M j, H:i'), 'status' => $c->status, 'snapshot' => ['id' => $c->id, 'status' => $c->status] + (array) $c->body])->all(),
            'usage' => $this->usage($project),
        ];
    }

    /** @return array<string, mixed> */
    private function usage(Project $project): array
    {
        $today = Carbon::today();
        $weeks = $requests = [];
        for ($i = 5; $i >= 0; $i--) {
            $from = $today->copy()->subDays($i * 7 + 6);
            $to = $today->copy()->subDays($i * 7)->endOfDay();
            $weeks[] = $from->toDateString();
            $requests[] = AiRequest::query()->where('project_id', $project->id)->whereBetween('created_at', [$from, $to])->count();
        }
        $since = $today->copy()->subDays(30);
        $by = [];
        foreach (self::PURPOSES as $key => $label) {
            $n = AiRequest::query()->where('project_id', $project->id)->where('purpose', $key)->where('created_at', '>=', $since)->count();
            if ($n > 0) {
                $by[$label] = $n;
            }
        }
        $base = AiRequest::query()->where('project_id', $project->id)->where('created_at', '>=', $since);

        return [
            'weeks' => $weeks, 'requests' => $requests, 'by_feature' => $by,
            'failed_30d' => (clone $base)->whereIn('status', ['failed', 'timeout', 'rate_limited', 'invalid'])->count(),
            'tokens_30d' => (int) (clone $base)->sum('tokens_in') + (int) (clone $base)->sum('tokens_out'),
        ];
    }

    private function providerName(string $p): string
    {
        return ['openai' => 'OpenAI-compatible', 'anthropic' => 'Anthropic (Claude)', 'fake' => 'Test double', 'none' => 'Not configured'][$p] ?? $p;
    }
}
