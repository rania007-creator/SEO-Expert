<?php

namespace Tests\Feature\Audit;

use App\Contracts\PageSpeedClient;
use App\Services\Audit\AuditRunner;
use App\Services\Audit\PageSpeed\FakePageSpeedClient;
use App\Services\Audit\PageSpeed\HttpPageSpeedClient;
use App\Services\Audit\PageSpeed\NullPageSpeedClient;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** M3.6: PageSpeed Insights is optional; without a key the audit simply has no Core Web Vitals. */
class PageSpeedTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    private function fake(): FakePageSpeedClient
    {
        return app(PageSpeedClient::class);
    }

    public function test_without_a_key_nothing_is_requested_and_the_audit_still_works(): void
    {
        [$project, $crawl] = $this->auditedProject();

        $this->assertFalse($this->fake()->enabled());
        $this->assertSame([], $this->fake()->requested);
        $this->assertNull($crawl->pages()->whereNotNull('page_metrics')->first());
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertOk()->assertDontSee('Core Web Vitals');
    }

    public function test_metrics_are_stored_for_the_home_page_and_the_most_linked_pages_only(): void
    {
        $this->fake()->enabled = true;
        config(['seo.audit.pagespeed.max_pages' => 2]);
        [$project, $crawl] = $this->auditedProject();
        $this->addPage($crawl, '/popular', ['depth' => 1, 'inbound_links' => 50]);
        $this->addPage($crawl, '/quiet', ['depth' => 1, 'inbound_links' => 1]);
        $crawl->pages()->update(['page_metrics' => null, 'inbound_links' => 0]);
        $crawl->pages()->where('url', 'like', '%/popular')->update(['inbound_links' => 50]);
        $this->fake()->requested = [];

        app(AuditRunner::class)->run($crawl);

        $withMetrics = $crawl->pages()->whereNotNull('page_metrics')->orderBy('depth')->pluck('url')->all();
        $this->assertSame([$project->base_url.'/', $project->base_url.'/popular'], $withMetrics);
        $this->assertCount(2, $this->fake()->requested);
        $metrics = $crawl->pages()->where('depth', 0)->first()->page_metrics;
        $this->assertSame(87, $metrics['performance_score']);
        $this->assertSame(2100, $metrics['lcp_ms']);
        $this->assertArrayHasKey('collected_at', $metrics);
    }

    public function test_a_failed_request_is_skipped_without_failing_the_audit(): void
    {
        $this->fake()->enabled = true;
        [$project, $crawl] = $this->auditedProject();
        $crawl->pages()->update(['page_metrics' => null]);
        $this->fake()->answers[$project->base_url.'/'] = null;

        app(AuditRunner::class)->run($crawl);

        $this->assertSame('completed', $crawl->fresh()->analysis_status->value);
        $this->assertNull($crawl->pages()->where('depth', 0)->first()->page_metrics);
    }

    public function test_core_web_vitals_are_shown_on_the_overview_and_the_page_detail(): void
    {
        $this->fake()->enabled = true;
        [$project, $crawl] = $this->auditedProject();
        app(AuditRunner::class)->run($crawl);
        $home = $crawl->pages()->where('depth', 0)->first();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertOk()->assertSee('Core Web Vitals')->assertSee('2.1 s');
        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/pages/{$home->id}")->assertOk()->assertSee('Core Web Vitals')->assertSee('mobile');
    }

    public function test_the_real_client_is_chosen_only_when_a_key_is_configured_and_parses_lighthouse(): void
    {
        $this->assertFalse((new NullPageSpeedClient)->enabled());
        $this->assertNull((new NullPageSpeedClient)->analyze('https://x.test/'));

        config(['seo.audit.pagespeed.key' => '']);
        $this->assertFalse((new HttpPageSpeedClient)->enabled());
        $this->assertNull((new HttpPageSpeedClient)->analyze('https://x.test/'));

        config(['seo.audit.pagespeed.key' => 'test-key-not-real']);
        Http::fake(['www.googleapis.com/*' => Http::response(['lighthouseResult' => [
            'categories' => ['performance' => ['score' => 0.91]],
            'audits' => ['largest-contentful-paint' => ['numericValue' => 2345.6], 'cumulative-layout-shift' => ['numericValue' => 0.0512], 'first-contentful-paint' => ['numericValue' => 999.4], 'total-blocking-time' => ['numericValue' => 120.2]],
        ]])]);

        $result = (new HttpPageSpeedClient)->analyze('https://x.test/', 'mobile');

        $this->assertSame(['performance_score' => 91, 'lcp_ms' => 2346, 'cls' => 0.051, 'fcp_ms' => 999, 'tbt_ms' => 120, 'strategy' => 'mobile'], $result);
    }

    public function test_http_errors_and_exceptions_give_null_and_never_leak_the_key(): void
    {
        config(['seo.audit.pagespeed.key' => 'super-secret-key']);
        Http::fake(['www.googleapis.com/*' => Http::response('quota', 429)]);
        $this->assertNull((new HttpPageSpeedClient)->analyze('https://x.test/'));

        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$reported) {
            $reported[] = $e->getMessage();
        });
        Http::fake(['www.googleapis.com/*' => fn () => throw new \RuntimeException('failed for https://www.googleapis.com/?key=super-secret-key')]);

        $this->assertNull((new HttpPageSpeedClient)->analyze('https://x.test/'));
        foreach ($reported as $message) {
            $this->assertStringNotContainsString('super-secret-key', $message);
        }
    }
}
