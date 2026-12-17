<?php

declare(strict_types=1);

namespace Tests\Feature\Keywords;

use App\Models\Opportunity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAuditData;
use Tests\Concerns\BuildsKeywordData;
use Tests\TestCase;

/** M6.9: the crawl page detail lists the keywords and opportunities of that page; opportunities raise confidence when the page was crawled. */
class KeywordPageDetailTest extends TestCase
{
    use BuildsAuditData, BuildsKeywordData, RefreshDatabase;

    public function test_page_detail_shows_its_keywords_and_opportunities(): void
    {
        $p = $this->newProject();
        $crawl = $this->completedCrawl($p);
        $page = $this->addPage($crawl, '/a');
        $other = $this->addPage($crawl, '/g');
        $this->seedOpportunityDataset($p);
        $this->runPipeline($p);

        $this->actingAs($p->owner)->get(route('crawls.pages.show', [$p, $crawl, $page]))->assertOk()
            ->assertSee('Keywords and opportunities')->assertSee('quick win kw')->assertSee('Quick win');
        $this->actingAs($p->owner)->get(route('crawls.pages.show', [$p, $crawl, $other]))->assertOk()->assertDontSee('Keywords and opportunities');
    }

    public function test_confidence_is_higher_when_the_url_is_a_crawled_page(): void
    {
        $p = $this->newProject();
        $crawl = $this->completedCrawl($p);
        $this->addPage($crawl, '/a');
        $this->seedOpportunityDataset($p);
        $this->runPipeline($p);

        $this->assertEqualsWithDelta(0.85, Opportunity::where('type', 'quick_win')->first()->metrics['confidence'], 0.0001);   // crawl + search data agree
        $this->assertEqualsWithDelta(0.65, Opportunity::where('type', 'low_ctr')->first()->metrics['confidence'], 0.0001);    // /b was never crawled
    }
}
