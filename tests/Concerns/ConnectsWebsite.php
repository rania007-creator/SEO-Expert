<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\IntegrationStatus;
use App\Models\Integration;
use App\Models\Project;
use App\Services\Crawler\FakeHttpFetcher;
use Tests\Support\FakeCustomApiSite;
use Tests\Support\FakeWordPressSite;

/** Module 10 tests: a simulated website plus a stored, working connection to it. */
trait ConnectsWebsite
{
    /** @param array<string, mixed> $meta */
    protected function connectWordPress(Project $project, ?FakeWordPressSite $site = null, array $meta = [], string $password = FakeWordPressSite::PASSWORD): FakeWordPressSite
    {
        $site ??= new FakeWordPressSite($project->domain, app(FakeHttpFetcher::class));
        Integration::query()->create([
            'project_id' => $project->id, 'provider' => 'wordpress', 'status' => IntegrationStatus::Connected, 'external_account' => FakeWordPressSite::USER,
            'property_identifier' => 'https://'.$project->domain, 'credentials' => ['username' => FakeWordPressSite::USER, 'password' => $password],
            'meta' => $meta + ['plugin' => 'yoast', 'helper' => true, 'can_edit' => true, 'can_delete' => true, 'rest' => 'pretty'], 'connected_at' => now(),
        ]);

        return $site->install();
    }

    /** @param array<string, mixed> $meta */
    protected function connectCustomApi(Project $project, ?FakeCustomApiSite $site = null, array $meta = [], bool $signed = false): FakeCustomApiSite
    {
        $site ??= new FakeCustomApiSite($project->domain, app(FakeHttpFetcher::class));
        Integration::query()->create([
            'project_id' => $project->id, 'provider' => 'custom_api', 'status' => IntegrationStatus::Connected, 'property_identifier' => $site->base(),
            'credentials' => ['token' => FakeCustomApiSite::TOKEN] + ($signed ? ['secret' => FakeCustomApiSite::SECRET] : []),
            'meta' => $meta + ['fields' => $site->fields, 'redirects' => $site->offersRedirects, 'site_name' => 'Fake shop'], 'connected_at' => now(),
        ]);

        return $site->install();
    }
}
