<?php

namespace Tests\Feature\Google;

use App\Services\Google\GoogleApiException;
use App\Services\Google\HttpAnalyticsClient;
use App\Services\Google\HttpSearchConsoleClient;
use App\Services\Google\QuotaExceededException;
use App\Support\Clock;
use App\Support\FakeSleeper;
use App\Support\Sleeper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsGoogleData;
use Tests\TestCase;

/**
 * M5.5: the real clients against Http::fake() and JSON fixtures in tests/Fixtures/google (written in the documented
 * shape of Google's answers; they are not captures of a live account). Error policy: 401 refresh once, 403, 429, 5xx, malformed.
 */
class GoogleClientsTest extends TestCase
{
    use BuildsGoogleData, RefreshDatabase;

    private FakeSleeper $sleeper;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $this->sleeper = new FakeSleeper;
        $this->app->instance(Sleeper::class, $this->sleeper);
    }

    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/Fixtures/google/$name")), true);
    }

    public function test_sites_list_skips_malformed_entries_and_names_the_types(): void
    {
        Http::fake(['www.googleapis.com/webmasters/v3/sites' => Http::response($this->fixture('sites.json'))]);

        $sites = app(HttpSearchConsoleClient::class)->listSites($this->connectedIntegration());

        $this->assertCount(4, $sites);
        $this->assertSame(['id' => 'sc-domain:example-shop.com', 'type' => 'Domain', 'level' => 'siteOwner'], $sites[0]);
        $this->assertSame('URL prefix', $sites[1]['type']);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer ya29.test-access-token'));
    }

    public function test_search_query_sends_the_documented_body_and_skips_malformed_rows(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response($this->fixture('search-analytics.json'))]);

        $rows = app(HttpSearchConsoleClient::class)->query($this->connectedIntegration(), 'sc-domain:example-shop.com', '2026-12-01', '2026-12-07', ['date', 'query', 'page', 'country', 'device'], 25000, 50000);

        $this->assertCount(3, $rows);                          // the row with one key was skipped
        $this->assertSame(['2026-12-01', 'Running Shoes', 'https://example-shop.com/running-shoes/', 'usa', 'MOBILE'], $rows[0]['keys']);
        Http::assertSent(function ($r) {
            return str_contains($r->url(), '/sites/sc-domain%3Aexample-shop.com/searchAnalytics/query')
                && $r['startDate'] === '2026-12-01' && $r['endDate'] === '2026-12-07' && $r['rowLimit'] === 25000 && $r['startRow'] === 50000
                && $r['dataState'] === 'final' && $r['dimensions'] === ['date', 'query', 'page', 'country', 'device'];
        });
    }

    public function test_analytics_properties_and_report_are_parsed(): void
    {
        Http::fake([
            'analyticsadmin.googleapis.com/*' => Http::response($this->fixture('account-summaries.json')),
            'analyticsdata.googleapis.com/*' => Http::response($this->fixture('run-report.json')),
        ]);
        $client = app(HttpAnalyticsClient::class);
        $integration = $this->connectedIntegration();

        $props = $client->listProperties($integration);
        $this->assertSame([['id' => 'properties/318204455', 'name' => 'Example Shop - GA4', 'account' => 'Example Shop'], ['id' => 'properties/402991007', 'name' => 'Example Shop - Staging', 'account' => 'Example Shop']], $props);

        $report = $client->runReport($integration, 'properties/318204455', '2026-12-01', '2026-12-07', ['date', 'landingPage'], ['sessions', 'totalUsers', 'engagedSessions', 'engagementRate', 'keyEvents']);
        $this->assertCount(2, $report['rows']);                 // the row with one dimension was skipped
        $this->assertSame(['20261201', '/running-shoes/'], $report['rows'][0]['dimensions']);
        $this->assertSame([40.0, 33.0, 25.0, 0.625, 2.0], $report['rows'][0]['metrics']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'properties/318204455:runReport')
            && $r['dimensionFilter']['filter']['stringFilter']['value'] === 'Organic Search');
    }

    public function test_an_invalid_analytics_property_identifier_is_refused_before_any_request(): void
    {
        Http::fake();

        $this->expectException(GoogleApiException::class);
        try {
            app(HttpAnalyticsClient::class)->runReport($this->connectedIntegration(), 'properties/1/../../x', '2026-12-01', '2026-12-02', ['date'], ['sessions']);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_a_401_refreshes_the_token_once_and_retries(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.REFRESHED', 'expires_in' => 3600]),
            'www.googleapis.com/webmasters/v3/sites' => Http::sequence()->push(['error' => ['code' => 401]], 401)->push($this->fixture('sites.json')),
        ]);

        $sites = app(HttpSearchConsoleClient::class)->listSites($this->connectedIntegration());

        $this->assertCount(4, $sites);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/sites') && $r->hasHeader('Authorization', 'Bearer ya29.REFRESHED'));
    }

    public function test_a_second_401_is_an_error_not_a_loop(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.REFRESHED', 'expires_in' => 3600]),
            'www.googleapis.com/webmasters/v3/sites' => Http::response(['error' => 'nope'], 401),
        ]);

        $this->expectException(GoogleApiException::class);
        app(HttpSearchConsoleClient::class)->listSites($this->connectedIntegration());
    }

    public function test_403_is_a_permission_error_and_not_retried(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response(['error' => ['message' => 'secret detail']], 403)]);

        try {
            app(HttpSearchConsoleClient::class)->listSites($this->connectedIntegration());
            $this->fail('Expected exception');
        } catch (GoogleApiException $e) {
            $this->assertSame(403, $e->status);
            $this->assertFalse($e->retryable);
            $this->assertStringNotContainsString('secret detail', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_429_and_quota_403_become_a_delayed_retry(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::sequence()->push('', 429, ['Retry-After' => '120'])->push(['error' => ['errors' => [['reason' => 'rateLimitExceeded']]]], 403)]);
        $client = app(HttpSearchConsoleClient::class);
        $integration = $this->connectedIntegration();

        try {
            $client->listSites($integration);
            $this->fail('Expected quota exception');
        } catch (QuotaExceededException $e) {
            $this->assertSame(120, $e->retryAfter);
            $this->assertTrue($e->retryable);
        }
        $this->expectException(QuotaExceededException::class);
        $client->listSites($integration);
    }

    public function test_5xx_is_retried_with_backoff_then_succeeds(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::sequence()->push('', 503)->push('', 500)->push($this->fixture('sites.json'))]);

        $sites = app(HttpSearchConsoleClient::class)->listSites($this->connectedIntegration());

        $this->assertCount(4, $sites);
        $this->assertSame([1000, 2000], $this->sleeper->sleeps);
    }

    public function test_persistent_5xx_gives_a_retryable_error(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response('', 502)]);

        try {
            app(HttpSearchConsoleClient::class)->listSites($this->connectedIntegration());
            $this->fail('Expected exception');
        } catch (GoogleApiException $e) {
            $this->assertTrue($e->retryable);
        }
        Http::assertSentCount(3);
    }

    public function test_a_payload_that_is_not_json_is_a_clean_error(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response('<html>gateway</html>', 200)]);

        $this->expectException(GoogleApiException::class);
        $this->expectExceptionMessage('unreadable');
        app(HttpSearchConsoleClient::class)->listSites($this->connectedIntegration());
    }

    public function test_the_token_is_refreshed_before_the_call_when_it_is_about_to_expire(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.FRESH', 'expires_in' => 3600]),
            'www.googleapis.com/*' => Http::response($this->fixture('sites.json')),
        ]);
        $integration = $this->connectedIntegration(attributes: ['token_expires_at' => Clock::now()->addSeconds(10)]);

        app(HttpSearchConsoleClient::class)->listSites($integration);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/sites') && $r->hasHeader('Authorization', 'Bearer ya29.FRESH'));
    }
}
