<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\IntegrationProvider;
use App\Enums\IntegrationStatus;
use App\Models\Integration;
use App\Models\Project;
use App\Services\Google\FakeAnalytics;
use App\Services\Google\FakeSearchConsole;
use App\Services\Google\GoogleOAuthService;
use App\Services\Google\MetricNormalizer;
use App\Support\Clock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** A verified project with a connected Google integration and in-memory Google fakes (no network). */
trait BuildsGoogleData
{
    use CreatesProjects;

    protected function fakeSearch(): FakeSearchConsole
    {
        return app(FakeSearchConsole::class);
    }

    protected function fakeAnalytics(): FakeAnalytics
    {
        return app(FakeAnalytics::class);
    }

    protected function connectedIntegration(?Project $project = null, array $attributes = [], bool $withProperty = true): Integration
    {
        $project ??= $this->createProject(attributes: ['domain' => 'example-shop.com', 'base_url' => 'https://example-shop.com']);

        return Integration::create($attributes + [
            'project_id' => $project->id,
            'connected_by' => $project->owner_id,
            'provider' => IntegrationProvider::GoogleSearchConsole,
            'status' => IntegrationStatus::Connected,
            'credentials' => ['access_token' => 'ya29.test-access-token', 'refresh_token' => '1//test-refresh-token'],
            'scopes' => GoogleOAuthService::scopes(),
            'token_expires_at' => Clock::now()->addHour(),
            'connected_at' => Clock::now(),
            'property_identifier' => $withProperty ? 'sc-domain:example-shop.com' : null,
            'meta' => ['properties' => [
                'gsc' => [
                    ['id' => 'sc-domain:example-shop.com', 'type' => 'Domain', 'level' => 'siteOwner', 'level_ok' => true, 'mismatch' => false],
                    ['id' => 'https://other-brand.net/', 'type' => 'URL prefix', 'level' => 'siteOwner', 'level_ok' => true, 'mismatch' => true],
                    ['id' => 'sc-domain:old-shop.org', 'type' => 'Domain', 'level' => 'siteUnverifiedUser', 'level_ok' => false, 'mismatch' => true],
                ],
                'ga4' => [['id' => 'properties/318204455', 'name' => 'Example Shop GA4', 'account' => 'Example Shop']],
            ]],
        ]);
    }

    /** One logical Search Console row of the fake (see FakeSearchConsole). */
    protected function searchRow(string $date, string $query, string $page, int $clicks, int $impressions, float $position, string $country = 'usa', string $device = 'mobile', array $extra = []): array
    {
        return ['date' => $date, 'query' => $query, 'page' => $page, 'country' => $country, 'device' => $device, 'clicks' => $clicks, 'impressions' => $impressions, 'position' => $position] + $extra;
    }

    protected function day(int $daysAgo): string
    {
        return Carbon::parse(Clock::today())->subDays($daysAgo)->toDateString();
    }

    /** Inserts search rows straight into the table (explorer tests need exact numbers without running a sync). */
    protected function insertSearch(Project $project, array $rows): void
    {
        $now = now()->toDateTimeString();
        foreach ($rows as $r) {
            $query = MetricNormalizer::query($r['query'] ?? '');
            $page = MetricNormalizer::pageUrl($r['page'] ?? '');
            DB::table('search_metrics')->insert([
                'project_id' => $project->id, 'date' => $r['date'], 'query' => $query, 'query_hash' => sha1($query), 'page_url' => $page, 'page_hash' => sha1($page),
                'country' => strtoupper($r['country'] ?? 'usa'), 'device' => $r['device'] ?? 'mobile', 'search_appearance' => $r['appearance'] ?? '',
                'clicks' => $r['clicks'], 'impressions' => $r['impressions'], 'ctr' => $r['impressions'] ? $r['clicks'] / $r['impressions'] : 0, 'position' => $r['position'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
