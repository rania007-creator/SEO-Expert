<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Enums\IntegrationProvider;
use App\Models\Integration;
use App\Models\Project;
use App\Services\Crawler\SsrfGuard;
use App\Services\Execution\Adapters\CustomApiAdapter;
use App\Services\Execution\Adapters\WordPressAdapter;
use App\Services\Execution\Contracts\SiteAdapter;
use App\Services\Execution\Support\RequestSigner;
use App\Services\Execution\Support\SiteHttp;

/** Builds the adapter of a stored website connection, or of the details typed into the connection form (to test them before saving). */
class AdapterFactory
{
    public function __construct(private SsrfGuard $guard) {}

    public function forIntegration(Integration $integration): SiteAdapter
    {
        return $this->make($integration->provider->value, (string) $integration->property_identifier, (array) $integration->credentials, $integration->project, (array) $integration->meta);
    }

    /**
     * @param  array<string, mixed>  $credentials  wordpress: username + password; custom_api: token (+ optional secret)
     * @param  array<string, mixed>  $meta
     */
    public function make(string $provider, string $address, array $credentials, Project $project, array $meta = []): SiteAdapter
    {
        if ($provider === IntegrationProvider::Wordpress->value) {
            $basic = base64_encode((string) ($credentials['username'] ?? '').':'.str_replace(' ', '', (string) ($credentials['password'] ?? '')));

            return new WordPressAdapter(new SiteHttp($this->guard, $address, $project->domain, ['Authorization' => 'Basic '.$basic]), $meta);
        }
        if ($provider === IntegrationProvider::CustomApi->value) {
            $secret = (string) ($credentials['secret'] ?? '');

            return new CustomApiAdapter(new SiteHttp($this->guard, $address, $project->domain, ['Authorization' => 'Bearer '.(string) ($credentials['token'] ?? '')], $secret !== '' ? new RequestSigner($secret) : null), $meta);
        }

        throw new SiteException(SiteException::UNSUPPORTED, __('Unknown website connection type.'));
    }
}
