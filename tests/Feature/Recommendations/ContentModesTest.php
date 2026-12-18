<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Enums\Role;
use App\Models\AiRequest;
use App\Models\AuditLog;
use App\Models\CompetitorPage;
use App\Models\ContentSuggestion;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** M8.7: article ideas, content expansion and content refresh. Rule-based (no model), from stored data only, honest when data is missing, editable. */
class ContentModesTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    private function gen(Project $p, array $body, ?User $as = null)
    {
        return $this->actingAs($as ?? $p->owner)->postJson("/projects/{$p->id}/recommendations/content", $body);
    }

    private function assertNoModelWasUsed(Project $p): void
    {
        $this->assertCount(0, $this->llm()->requests);
        $this->assertSame(0, AiRequest::query()->where('project_id', $p->id)->count());
    }

    public function test_article_ideas_come_from_stored_gaps_and_are_labelled_template(): void
    {
        $project = $this->createProject();
        $this->addContentGap($project, 'Trail Shoe Grip', ['score' => 90, 'missing' => ['lug depth', 'rubber compounds']]);
        $this->addKeywordGap($project, 'waterproof hiking boots', ['score' => 50]);
        $this->addKeywordGap($project, 'dismissed idea', ['status' => 'dismissed']);

        $r = $this->gen($project, ['mode' => 'article_ideas'])->assertCreated()->json('brief');

        $this->assertSame('template', $r['source']);
        $this->assertSame('article_ideas', $r['mode']);
        $this->assertFalse($r['insufficient']);
        $titles = array_column($r['items'], 'title');
        $this->assertSame(['Create a page about “Trail Shoe Grip”', 'Write an article for “waterproof hiking boots”'], $titles);   // best score first, dismissed left out
        $this->assertStringContainsString('2 competitors cover this topic', $r['items'][0]['text']);
        $this->assertStringContainsString('lug depth, rubber compounds', $r['items'][0]['text']);
        $this->assertStringContainsString('2 competitors rank for this keyword and you do not rank for it.', $r['items'][1]['text']);
        $this->assertSame('Content gap, score 90 of 100', $r['items'][0]['why']);
        $this->assertNoModelWasUsed($project);
        $row = ContentSuggestion::query()->sole();
        $this->assertSame(['article_ideas', 'template', 'draft'], [$row->type, $row->source, $row->status]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'content.suggestions_generated', 'project_id' => $project->id]);
    }

    public function test_article_ideas_can_be_narrowed_by_topic_and_never_show_other_projects_data(): void
    {
        $project = $this->createProject();
        $other = $this->createProject();
        $this->addContentGap($project, 'Trail Shoe Grip');
        $this->addContentGap($project, 'Kitchen Knife Sharpening');
        $this->addContentGap($other, 'Secret Competitor Strategy');

        $r = $this->gen($project, ['mode' => 'article_ideas', 'topic' => 'shoe grip'])->assertCreated()->json('brief');

        $this->assertSame(['Create a page about “Trail Shoe Grip”'], array_column($r['items'], 'title'));
        $all = $this->gen($project, ['mode' => 'article_ideas'])->json('brief');
        $this->assertStringNotContainsString('Secret', json_encode($all));
    }

    public function test_without_data_every_mode_says_so_and_invents_nothing(): void
    {
        $project = $this->createProject();

        $ideas = $this->gen($project, ['mode' => 'article_ideas'])->assertCreated()->json('brief');
        $this->assertTrue($ideas['insufficient']);
        $this->assertSame([], $ideas['items']);
        $this->assertStringContainsString('Not enough data', $ideas['message']);

        $noCrawl = $this->gen($project, ['mode' => 'expansion', 'url' => '/guides/x'])->assertCreated()->json('brief');
        $this->assertTrue($noCrawl['insufficient']);
        $this->assertStringContainsString('No completed crawl', $noCrawl['message']);

        $this->completedCrawl($project);
        $missing = $this->gen($project, ['mode' => 'refresh', 'url' => '/nope'])->assertCreated()->json('brief');
        $this->assertTrue($missing['insufficient']);
        $this->assertStringContainsString('not found in the latest crawl', $missing['message']);
        $this->assertNoModelWasUsed($project);
    }

    public function test_expansion_suggests_missing_subtopics_search_queries_and_length_from_competitor_pages(): void
    {
        $project = $this->createProject();
        $crawl = $this->completedCrawl($project);
        $page = $this->addPage($crawl, '/guides/trail-shoes', ['title' => 'Trail Shoe Grip Guide', 'h1' => ['Trail Shoe Grip'], 'headings' => [['level' => 2, 'text' => 'Lug depth']], 'word_count' => 400, 'is_indexable' => true, 'status_code' => 200]);
        $this->addContentGap($project, 'Trail Shoe Grip', ['our_page' => $page->url, 'missing' => ['lug depth', 'rubber compounds', 'wet rock traction']]);
        $this->addOpportunity($project, 'trail shoes for wet rock', ['type' => 'quick_win', 'url' => $page->url]);
        $c = $this->makeCompetitor($project, 'rival-trail.com');
        foreach ([900, 1200, 1500] as $i => $words) {
            CompetitorPage::create(['competitor_id' => $c->id, 'url' => "https://rival-trail.com/p{$i}", 'url_hash' => sha1("p{$i}"), 'title' => 'Trail Shoe Grip explained '.$i, 'headings' => [], 'word_count' => $words, 'fetched_at' => now()]);
        }

        $r = $this->gen($project, ['mode' => 'expansion', 'url' => '/guides/trail-shoes'])->assertCreated()->json('brief');

        $titles = array_column($r['items'], 'title');
        $this->assertContains('Add a section: Rubber Compounds', $titles);
        $this->assertContains('Add a section: Wet Rock Traction', $titles);
        $this->assertNotContains('Add a section: Lug Depth', $titles, 'a subtopic the page already has a heading for is not suggested');
        $this->assertContains('Answer the search “trail shoes for wet rock” in its own section', $titles);
        $this->assertContains('Extend the page by about 800 words', $titles);   // median competitor 1200 - own 400
        $this->assertStringContainsString('median of 1200 words', collect($r['items'])->firstWhere('title', 'Extend the page by about 800 words')['text']);
        $this->assertSame('template', $r['source']);
        $this->assertNoModelWasUsed($project);
    }

    public function test_expansion_does_not_guess_a_length_gap_without_competitor_pages(): void
    {
        $project = $this->createProject();
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/guides/a', ['title' => 'Plain page', 'word_count' => 100, 'is_indexable' => true, 'status_code' => 200]);

        $r = $this->gen($project, ['mode' => 'expansion', 'url' => '/guides/a'])->json('brief');

        $this->assertTrue($r['insufficient']);
        $this->assertSame([], $r['items']);
    }

    public function test_refresh_lists_the_pages_open_findings_declining_searches_and_gap(): void
    {
        $project = $this->createProject();
        $crawl = $this->completedCrawl($project);
        $page = $this->addPage($crawl, '/guides/a', ['title' => 'Guide A', 'is_indexable' => true, 'status_code' => 200]);
        $this->addPage($crawl, '/guides/b', ['title' => 'Guide B', 'is_indexable' => true, 'status_code' => 200]);
        $this->addIssue($crawl, 'META_MISSING', $page, 'medium', 'on_page', ['details' => 'No meta description found.']);
        $this->addOpportunity($project, 'guide a basics', ['type' => 'declining', 'url' => $page->url, 'evidence' => 'Position fell from 4.1 to 9.3 in 28 days.']);
        $this->addContentGap($project, 'Guide A topic', ['our_page' => $page->url, 'action' => 'refresh', 'missing' => ['new regulations']]);

        $r = $this->gen($project, ['mode' => 'refresh', 'url' => $page->url])->assertCreated()->json('brief');

        $titles = array_column($r['items'], 'title');
        $this->assertCount(3, $titles);
        $this->assertStringStartsWith('Fix: ', $titles[0]);
        $this->assertSame('No meta description found.', $r['items'][0]['text']);
        $this->assertSame('Win back lost rankings for “guide a basics”', $titles[1]);
        $this->assertSame('Position fell from 4.1 to 9.3 in 28 days.', $r['items'][1]['text']);
        $this->assertSame('Update the page on “Guide A topic”', $titles[2]);
        $this->assertStringContainsString('new regulations', $r['items'][2]['text']);

        $clean = $this->gen($project, ['mode' => 'refresh', 'url' => '/guides/b'])->json('brief');
        $this->assertTrue($clean['insufficient'], 'a page with no findings gets an honest empty answer');
        $this->assertNoModelWasUsed($project);
    }

    public function test_items_can_be_reviewed_edited_and_saved_and_the_edit_is_audited(): void
    {
        $project = $this->createProject();
        $this->addContentGap($project, 'Trail Shoe Grip');
        $editor = $this->userWithRole($project, Role::Editor);
        $r = $this->gen($project, ['mode' => 'article_ideas'], $editor)->assertCreated()->json('brief');

        $res = $this->actingAs($editor)->patchJson("/projects/{$project->id}/recommendations/content/{$r['id']}", [
            'status' => 'accepted', 'items' => [['title' => 'My own <b>title</b>', 'text' => 'Reworded details.']],
        ])->assertOk();

        $this->assertSame('My own title', $res->json('brief.items.0.title'));
        $this->assertSame('accepted', $res->json('status'));
        $body = ContentSuggestion::query()->findOrFail($r['id'])->body;
        $this->assertSame('Reworded details.', $body['items'][0]['text']);
        $this->assertSame('Content gap, score 80 of 100', $body['items'][0]['why'], 'the stored evidence line is not editable');
        $this->assertSame(1, AuditLog::query()->where('event', 'content.suggestion_edited')->count());

        $bad = fn (array $items) => $this->actingAs($editor)->patchJson("/projects/{$project->id}/recommendations/content/{$r['id']}", ['items' => $items]);
        $bad([['title' => 'ab', 'text' => 'x']])->assertStatus(422)->assertJsonValidationErrors('items.0.title');
        $bad([['title' => 'Fine title', 'text' => str_repeat('x', 801)]])->assertStatus(422)->assertJsonValidationErrors('items.0.text');
        $bad([['title' => 'Fine title'], ['title' => 'Extra item']])->assertStatus(422);   // the number of items cannot change
    }

    public function test_roles_and_validation(): void
    {
        $project = $this->createProject();
        $this->addContentGap($project, 'Trail Shoe Grip');

        $this->gen($project, ['mode' => 'article_ideas'], $this->userWithRole($project, Role::Viewer))->assertForbidden();
        $this->gen($project, ['mode' => 'article_ideas'], $this->userWithRole($project, Role::SeoManager))->assertCreated();
        $this->gen($project, ['mode' => 'nonsense'])->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->gen($project, ['mode' => 'expansion'])->assertStatus(422)->assertJsonValidationErrors('url');
        $this->gen($project, ['mode' => 'refresh', 'url' => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors('url');
        $this->gen($project, ['mode' => 'article_ideas', 'topic' => str_repeat('a', 81)])->assertStatus(422)->assertJsonValidationErrors('topic');
        $this->actingAs($this->userWithRole($project, Role::Viewer))->patchJson("/projects/{$project->id}/recommendations/content/".ContentSuggestion::query()->firstOrFail()->id, ['items' => [['title' => 'Edited by a viewer']]])->assertForbidden();
    }

    public function test_the_brief_mode_is_unchanged_and_the_history_shows_every_mode(): void
    {
        $project = $this->createProject();
        $this->addContentGap($project, 'Trail Shoe Grip');
        $this->gen($project, ['mode' => 'article_ideas'])->assertCreated();
        $brief = $this->gen($project, ['keyword' => 'trail running shoes', 'type' => 'blog_post', 'tone' => 'clear', 'length' => 'medium'])->assertCreated()->json('brief');

        $this->assertArrayHasKey('outline', $brief);
        $this->assertArrayNotHasKey('items', $brief);
        $data = $this->actingAs($project->owner)->getJson("/projects/{$project->id}/recommendations/data")->json();
        $this->assertSame(['brief', 'article_ideas', 'expansion', 'refresh'], array_keys($data['assistant']['modes']));
        $this->assertContains('Article ideas', array_column($data['history'], 'type'));
        $this->assertContains('Blog post', array_column($data['history'], 'type'));
    }
}
