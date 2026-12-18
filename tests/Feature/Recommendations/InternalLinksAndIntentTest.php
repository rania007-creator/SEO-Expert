<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Contracts\LlmClient;
use App\Models\InternalLinkSuggestion;
use App\Models\Keyword;
use App\Models\KeywordIntentLabel;
use App\Models\Page;
use App\Models\Project;
use App\Services\Ai\IntentLabeler;
use App\Services\Ai\InternalLinkSuggester;
use App\Services\Ai\LlmException;
use App\Services\Ai\UnconfiguredLlmClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** M8.8 internal linking and M8.9 search-intent labelling. */
class InternalLinksAndIntentTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    /** @return array{0: Project, 1: array<string, Page>} */
    private function site(): array
    {
        $project = $this->newProject();
        $crawl = $this->completedCrawl($project);
        $ok = ['is_indexable' => true, 'status_code' => 200, 'lang' => 'en', 'meta_description' => null];
        $p = [
            'orphan' => $this->addPage($crawl, '/guides/trail-shoe-grip', $ok + ['title' => 'Trail Shoe Grip Explained | Shop', 'is_orphan' => true, 'inbound_links' => 0, 'headings' => [['level' => 1, 'text' => 'Trail shoe grip'], ['level' => 2, 'text' => 'Lug depth']], 'text_excerpt' => 'Trail shoe grip depends on lug depth and rubber.']),
            'similar' => $this->addPage($crawl, '/blog/choosing-trail-shoes', $ok + ['title' => 'Choosing Trail Shoes', 'inbound_links' => 5, 'headings' => [['level' => 2, 'text' => 'Grip and lug depth']], 'text_excerpt' => 'When choosing trail shoes, check the grip, the lug depth and the rubber.']),
            'linked' => $this->addPage($crawl, '/blog/trail-shoe-lugs', $ok + ['title' => 'Trail Shoe Lugs', 'inbound_links' => 5, 'text_excerpt' => 'Lug depth and grip on trail shoes.']),
            'unrelated' => $this->addPage($crawl, '/recipes/pasta', $ok + ['title' => 'Cooking Pasta', 'inbound_links' => 5, 'text_excerpt' => 'Boil water and salt it.']),
        ];
        $this->addLink($p['linked'], $p['orphan']);          // already links to the orphan: must not be suggested again

        return [$project, $p];
    }

    public function test_orphan_page_gets_link_ideas_from_similar_pages_only(): void
    {
        [$project, $p] = $this->site();

        $n = app(InternalLinkSuggester::class)->run($project);

        $rows = InternalLinkSuggestion::query()->where('project_id', $project->id)->get();
        $this->assertSame($rows->where('status', 'suggested')->count(), $n);
        $sources = $rows->where('target_url', $p['orphan']->url)->pluck('source_url')->all();
        $this->assertContains($p['similar']->url, $sources);
        $this->assertNotContains($p['linked']->url, $sources);       // the link exists already
        $this->assertNotContains($p['unrelated']->url, $sources);    // not similar enough
        $this->assertNotContains($p['orphan']->url, $sources);       // no self links
        $idea = $rows->firstWhere('source_url', $p['similar']->url);
        $this->assertSame('trail shoe grip explained', $idea->anchor);
        $this->assertStringContainsString('has no internal links at all', $idea->reason);
        $this->assertGreaterThan(0, $idea->relevance);
        $this->assertSame(0, InternalLinkSuggestion::query()->whereColumn('source_hash', 'target_hash')->count());
    }

    public function test_the_keyword_of_the_target_page_is_the_anchor_and_a_missing_phrase_is_flagged(): void
    {
        [$project, $p] = $this->site();
        Keyword::create(['project_id' => $project->id, 'keyword' => 'grip on wet rock', 'normalized' => 'grip on wet rock', 'target_url' => $p['orphan']->url, 'source' => 'manual']);

        app(InternalLinkSuggester::class)->run($project);

        $idea = InternalLinkSuggestion::query()->where('source_url', $p['similar']->url)->where('target_url', $p['orphan']->url)->sole();
        $this->assertSame('grip on wet rock', $idea->anchor);
        $this->assertTrue($idea->needs_insertion);
    }

    public function test_decisions_survive_a_rerun_and_stale_ideas_are_removed_without_duplicates(): void
    {
        [$project, $p] = $this->site();
        $suggester = app(InternalLinkSuggester::class);
        $suggester->run($project);
        $idea = InternalLinkSuggestion::query()->where('source_url', $p['similar']->url)->sole();
        $idea->update(['status' => 'dismissed']);
        $count = InternalLinkSuggestion::query()->count();

        $suggester->run($project);

        $this->assertSame($count, InternalLinkSuggestion::query()->count());
        $this->assertSame('dismissed', $idea->fresh()->status);

        // Once the page links to the orphan, the waiting idea disappears.
        $other = InternalLinkSuggestion::query()->where('status', 'suggested')->first();
        if ($other !== null) {
            $source = Page::query()->where('url', $other->source_url)->first();
            $this->addLink($source, Page::query()->where('url', $other->target_url)->first());
            $suggester->run($project);
            $this->assertNull(InternalLinkSuggestion::query()->find($other->id));
        }
    }

    public function test_a_source_page_gets_at_most_the_configured_number_of_ideas(): void
    {
        [$project] = $this->site();
        config(['seo.ai.links.max_per_source' => 1, 'seo.ai.links.min_similarity' => 0.01]);

        app(InternalLinkSuggester::class)->run($project);

        $max = InternalLinkSuggestion::query()->selectRaw('source_hash, count(*) c')->groupBy('source_hash')->get()->max('c');
        $this->assertLessThanOrEqual(1, $max);
    }

    public function test_no_crawl_means_no_ideas(): void
    {
        $this->assertSame(0, app(InternalLinkSuggester::class)->run($this->newProject()));
    }

    private function keywords(Project $project): void
    {
        foreach (['buy trail shoes' => 'transactional', 'best trail shoes' => null, 'shoe grip lugs' => 'informational'] as $k => $intent) {
            Keyword::create(['project_id' => $project->id, 'keyword' => $k, 'normalized' => $k, 'intent' => $intent, 'source' => 'manual', 'current_impressions' => 100]);
        }
    }

    public function test_ai_labels_are_stored_next_to_the_rule_labels_and_agreeing_high_confidence_ones_are_confirmed(): void
    {
        $project = $this->newProject();
        $this->keywords($project);
        $this->llm()->reply(['labels' => [
            ['keyword' => 'buy trail shoes', 'intent' => 'transactional', 'confidence' => 0.95, 'reason' => 'Buy means purchase.'],
            ['keyword' => 'best trail shoes', 'intent' => 'commercial', 'confidence' => 0.7, 'reason' => 'Comparison wording.'],
            ['keyword' => 'invented keyword', 'intent' => 'local', 'confidence' => 0.9],
            ['keyword' => 'shoe grip lugs', 'intent' => 'nonsense', 'confidence' => 0.9],
        ]]);

        $n = app(IntentLabeler::class)->run($project);

        $this->assertSame(2, $n);
        $buy = KeywordIntentLabel::query()->where('project_id', $project->id)->whereHas('keyword', fn ($q) => $q->where('keyword', 'buy trail shoes'))->sole();
        $this->assertSame(['transactional', 'transactional', 'confirmed', 'transactional'], [$buy->rule_intent, $buy->ai_intent, $buy->status, $buy->final_intent]);
        $best = KeywordIntentLabel::query()->whereHas('keyword', fn ($q) => $q->where('keyword', 'best trail shoes'))->sole();
        $this->assertSame(['commercial', 'commercial', 'pending', null], [$best->rule_intent, $best->ai_intent, $best->status, $best->final_intent]);   // the rules agree, but 70% confidence is below the auto-confirm bar
        $this->assertSame(3, KeywordIntentLabel::query()->count());
        $this->assertNull(KeywordIntentLabel::query()->whereHas('keyword', fn ($q) => $q->where('keyword', 'shoe grip lugs'))->sole()->ai_intent);
        $this->assertStringContainsString('"buy trail shoes"', $this->llm()->requests[0]->user);
    }

    public function test_without_a_provider_only_rule_labels_are_listed_and_a_failure_changes_nothing(): void
    {
        $project = $this->newProject();
        $this->keywords($project);
        $this->llm()->failAlways(LlmException::SERVER);

        $this->assertSame(0, app(IntentLabeler::class)->run($project));
        $this->assertSame(3, KeywordIntentLabel::query()->count());
        $this->assertSame(0, KeywordIntentLabel::query()->whereNotNull('ai_intent')->count());

        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);
        $this->app->forgetInstance(IntentLabeler::class);
        $this->assertSame(0, app(IntentLabeler::class)->run($project));
    }

    public function test_the_final_choice_updates_the_keyword_like_a_manual_override_and_can_be_cleared(): void
    {
        $project = $this->newProject();
        $this->keywords($project);
        app(IntentLabeler::class)->run($project);
        $label = KeywordIntentLabel::query()->whereHas('keyword', fn ($q) => $q->where('keyword', 'shoe grip lugs'))->sole();
        $label->update(['ai_intent' => 'commercial']);

        app(IntentLabeler::class)->choose($label, 'commercial');
        $k = $label->keyword->fresh();
        $this->assertSame(['commercial', true, 'confirmed'], [$k->intent, (bool) $k->intent_manual, $label->fresh()->status]);

        app(IntentLabeler::class)->choose($label->fresh(), 'local');
        $this->assertSame('overridden', $label->fresh()->status);

        app(IntentLabeler::class)->choose($label->fresh(), null);
        $k = $label->keyword->fresh();
        $this->assertSame(['informational', false, 'pending'], [$k->intent, (bool) $k->intent_manual, $label->fresh()->status]);
    }
}
