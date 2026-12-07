<?php

namespace Tests\Feature\Audit;

use App\Services\Audit\Rules\LargeHtmlRule;
use App\Services\Audit\Rules\SlowResponseRule;
use App\Services\Audit\Rules\TooManyResourcesRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAuditData;
use Tests\TestCase;

/** FR-17 (performance part): boundary tests for the three performance rules. */
class PerformanceRulesTest extends TestCase
{
    use BuildsAuditData, RefreshDatabase;

    public function test_slow_response_boundary(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/exact', ['response_time_ms' => 1500]);
        $this->addPage($crawl, '/slow', ['response_time_ms' => 1501]);
        $this->addPage($crawl, '/unknown', ['response_time_ms' => null]);
        $this->addPage($crawl, '/blocked', ['response_time_ms' => 9000, 'blocked_by_robots' => true]);

        $this->assertSame(['/slow'], $this->paths($this->evaluate(SlowResponseRule::class, $crawl), $crawl));
        $this->assertSame(['/exact', '/slow'], $this->paths($this->evaluate(SlowResponseRule::class, $crawl, ['slow_ms' => 1000]), $crawl));
    }

    public function test_large_html_boundary_and_html_only(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/exact', ['size_bytes' => 1024 * 1024]);
        $this->addPage($crawl, '/large', ['size_bytes' => 1024 * 1024 + 1]);
        $this->addPage($crawl, '/video', ['size_bytes' => 9 * 1024 * 1024, 'content_type' => 'video/mp4']);

        $this->assertSame(['/large'], $this->paths($this->evaluate(LargeHtmlRule::class, $crawl), $crawl));
    }

    public function test_too_many_resources_counts_scripts_styles_and_images(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/exact', ['scripts_count' => 40, 'stylesheets_count' => 10, 'images_count' => 50]);
        $this->addPage($crawl, '/heavy', ['scripts_count' => 40, 'stylesheets_count' => 11, 'images_count' => 50]);
        $this->addPage($crawl, '/light', ['scripts_count' => 2, 'stylesheets_count' => 1, 'images_count' => 3]);

        $issues = $this->evaluate(TooManyResourcesRule::class, $crawl);

        $this->assertSame(['/heavy'], $this->paths($issues, $crawl));
        $this->assertSame(11, $issues[0]->evidence['stylesheets']);
    }
}
