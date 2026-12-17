<?php

namespace Tests\Feature\Google;

use App\Enums\IntegrationStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Integration;
use App\Models\User;
use App\Services\Google\GoogleApiException;
use App\Services\Google\GoogleOAuthService;
use App\Services\Google\TokenManager;
use App\Services\Google\TokenRevokedException;
use App\Support\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsGoogleData;
use Tests\TestCase;

/** M5.2 / M5.3 / TC-24: OAuth flow (state, scopes, denial), encrypted credentials, token refresh, invalid_grant, no secret leaks. */
class GoogleOAuthAndTokenTest extends TestCase
{
    use BuildsGoogleData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'client-id.apps.googleusercontent.com', 'services.google.client_secret' => 'client-secret-value', 'services.google.redirect_uri' => 'http://localhost/integrations/google/callback']);
        $this->fakeSearch()->reset();
        $this->fakeAnalytics()->reset();
    }

    private function stateFor(User $user, $project): string
    {
        parse_str((string) parse_url(app(GoogleOAuthService::class)->authorizationUrl($user, $project), PHP_URL_QUERY), $q);

        return $q['state'];
    }

    private function tokenResponse(array $override = []): array
    {
        return $override + ['access_token' => 'ya29.SECRET-ACCESS', 'refresh_token' => '1//SECRET-REFRESH', 'expires_in' => 3599, 'scope' => implode(' ', GoogleOAuthService::scopes()), 'token_type' => 'Bearer'];
    }

    public function test_only_the_two_read_only_scopes_are_requested(): void
    {
        $this->assertSame(['https://www.googleapis.com/auth/webmasters.readonly', 'https://www.googleapis.com/auth/analytics.readonly'], GoogleOAuthService::scopes());

        $project = $this->createProject();
        $url = app(GoogleOAuthService::class)->authorizationUrl($project->owner, $project);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        $this->assertSame(implode(' ', GoogleOAuthService::scopes()), $q['scope']);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('consent', $q['prompt']);
        $this->assertSame('true', $q['include_granted_scopes']);
        $this->assertSame('code', $q['response_type']);
        $this->assertSame(40, strlen($q['state']));
        $this->assertStringNotContainsString('client-secret-value', $url);
    }

    public function test_an_unresolved_placeholder_in_the_redirect_uri_is_repaired(): void
    {
        config(['app.url' => 'http://localhost:8000']);
        $svc = app(GoogleOAuthService::class);

        config(['services.google.redirect_uri' => '${APP_URL}/integrations/google/callback']);
        $this->assertSame('http://localhost:8000/integrations/google/callback', $svc->redirectUri());

        config(['services.google.redirect_uri' => '${OTHER}/x']);
        $this->assertStringNotContainsString('${', $svc->redirectUri());

        config(['services.google.redirect_uri' => '']);
        $this->assertSame(route('google.callback'), $svc->redirectUri());
    }

    public function test_connect_redirects_the_owner_to_google_and_nobody_else(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->post(route('google.connect', $project))->assertRedirectContains('https://accounts.google.com/o/oauth2/v2/auth');

        foreach ([Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            $this->actingAs($this->userWithRole($project, $role))->post(route('google.connect', $project))->assertForbidden();
        }
    }

    public function test_connect_without_server_credentials_explains_instead_of_redirecting(): void
    {
        config(['services.google.client_id' => '', 'services.google.client_secret' => '']);
        $project = $this->createProject();

        $this->actingAs($project->owner)->post(route('google.connect', $project))->assertRedirect(route('google.index', $project))->assertSessionHas('error');
    }

    public function test_callback_stores_encrypted_tokens_loads_properties_and_audits(): void
    {
        $project = $this->createProject(attributes: ['domain' => 'example-shop.com', 'base_url' => 'https://example-shop.com']);
        $this->fakeSearch()->sites = [
            ['id' => 'sc-domain:example-shop.com', 'type' => 'Domain', 'level' => 'siteOwner'],
            ['id' => 'https://other-brand.net/', 'type' => 'URL prefix', 'level' => 'siteOwner'],
            ['id' => 'sc-domain:example-shop.com-old', 'type' => 'Domain', 'level' => 'siteUnverifiedUser'],
        ];
        $this->fakeAnalytics()->properties = [['id' => 'properties/1', 'name' => 'GA', 'account' => 'Acc']];
        Http::fake(['oauth2.googleapis.com/token' => Http::response($this->tokenResponse())]);
        $state = $this->stateFor($project->owner, $project);

        $this->actingAs($project->owner)->get(route('google.callback', ['code' => 'auth-code', 'state' => $state]))
            ->assertRedirect(route('google.index', $project))->assertSessionHas('success');

        $integration = Integration::firstOrFail();
        $this->assertSame(IntegrationStatus::Connected, $integration->status);
        $this->assertSame('1//SECRET-REFRESH', $integration->credentials['refresh_token']);       // decrypts through the model
        $raw = (string) DB::table('integrations')->value('credentials');
        $this->assertStringNotContainsString('SECRET', $raw);                                      // the column is ciphertext (TC-24)
        $this->assertStringNotContainsString('ya29', $raw);
        $this->assertTrue($integration->token_expires_at->isFuture());
        $gsc = collect($integration->meta['properties']['gsc']);
        $this->assertFalse($gsc->firstWhere('id', 'sc-domain:example-shop.com')['mismatch']);
        $this->assertTrue($gsc->firstWhere('id', 'https://other-brand.net/')['mismatch']);         // wrong-property warning
        $this->assertFalse($gsc->firstWhere('id', 'sc-domain:example-shop.com-old')['level_ok']);
        $this->assertCount(1, $integration->meta['properties']['ga4']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'integration.connected', 'project_id' => $project->id]);
        $log = AuditLog::where('event', 'integration.connected')->first();
        $this->assertStringNotContainsString('SECRET', json_encode($log->toArray()));
        Http::assertSent(fn ($r) => $r['code'] === 'auth-code' && $r['grant_type'] === 'authorization_code');
    }

    public function test_a_tampered_unknown_or_malformed_state_is_rejected_and_nothing_is_stored(): void
    {
        $project = $this->createProject();
        Http::fake();

        foreach (['', 'x', str_repeat('A', 40), '../../etc/passwd'] as $state) {
            $this->actingAs($project->owner)->get(route('google.callback', ['code' => 'c', 'state' => $state]))
                ->assertRedirect(route('google.overview'))->assertSessionHas('error');
        }
        $this->assertSame(0, Integration::count());
        Http::assertNothingSent();
    }

    public function test_a_state_can_be_used_only_once(): void
    {
        $project = $this->createProject();
        Http::fake(['oauth2.googleapis.com/token' => Http::response($this->tokenResponse())]);
        $state = $this->stateFor($project->owner, $project);

        $this->actingAs($project->owner)->get(route('google.callback', ['code' => 'c', 'state' => $state]))->assertSessionHas('success');
        Integration::query()->delete();
        $this->actingAs($project->owner)->get(route('google.callback', ['code' => 'c', 'state' => $state]))->assertSessionHas('error');

        $this->assertSame(0, Integration::count());
    }

    public function test_an_expired_state_is_rejected(): void
    {
        $project = $this->createProject();
        Http::fake();
        $state = $this->stateFor($project->owner, $project);

        $this->travel(11)->minutes();
        $this->actingAs($project->owner)->get(route('google.callback', ['code' => 'c', 'state' => $state]))->assertSessionHas('error');

        $this->assertSame(0, Integration::count());
        Http::assertNothingSent();
    }

    public function test_a_state_issued_to_another_user_is_rejected(): void
    {
        $project = $this->createProject();
        $attacker = User::factory()->create();
        Http::fake();
        $state = $this->stateFor($project->owner, $project);

        $this->actingAs($attacker)->get(route('google.callback', ['code' => 'c', 'state' => $state]))->assertSessionHas('error');

        $this->assertSame(0, Integration::count());
    }

    public function test_a_member_without_owner_rights_cannot_finish_a_connection(): void
    {
        $project = $this->createProject();
        $manager = $this->userWithRole($project, Role::SeoManager);
        Http::fake();
        $state = $this->stateFor($manager, $project);   // forged: the connect route would have refused the manager

        $this->actingAs($manager)->get(route('google.callback', ['code' => 'c', 'state' => $state]))->assertSessionHas('error');

        $this->assertSame(0, Integration::count());
        Http::assertNothingSent();
    }

    public function test_denying_access_or_withholding_search_console_stores_nothing(): void
    {
        $project = $this->createProject();
        Http::fake(['oauth2.googleapis.com/token' => Http::response($this->tokenResponse(['scope' => GoogleOAuthService::SCOPE_ANALYTICS]))]);

        $this->actingAs($project->owner)->get(route('google.callback', ['error' => 'access_denied', 'state' => $this->stateFor($project->owner, $project)]))
            ->assertRedirect(route('google.index', $project))->assertSessionHas('error');
        $this->actingAs($project->owner)->get(route('google.callback', ['code' => 'c', 'state' => $this->stateFor($project->owner, $project)]))
            ->assertSessionHas('error');

        $this->assertSame(0, Integration::count());
    }

    public function test_the_callback_needs_a_signed_in_user(): void
    {
        $this->get(route('google.callback', ['code' => 'c', 'state' => 'x']))->assertRedirect('/login');
    }

    // ---- Token lifecycle ---------------------------------------------------------------------------------------------

    public function test_a_valid_token_is_returned_without_calling_google(): void
    {
        Http::fake();
        $integration = $this->connectedIntegration();

        $this->assertSame('ya29.test-access-token', app(TokenManager::class)->validAccessToken($integration));
        Http::assertNothingSent();
    }

    public function test_an_expiring_token_is_refreshed_and_stored_encrypted(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.NEW-ACCESS', 'expires_in' => 3600])]);
        $integration = $this->connectedIntegration(attributes: ['token_expires_at' => Clock::now()->addSeconds(30)]);

        $token = app(TokenManager::class)->validAccessToken($integration);

        $this->assertSame('ya29.NEW-ACCESS', $token);
        $this->assertSame('ya29.NEW-ACCESS', $integration->refresh()->credentials['access_token']);
        $this->assertSame('1//test-refresh-token', $integration->credentials['refresh_token']);   // the refresh token is kept
        $this->assertStringNotContainsString('NEW-ACCESS', (string) DB::table('integrations')->value('credentials'));
        $this->assertTrue($integration->token_expires_at->gt(Clock::now()->addMinutes(30)));
        Http::assertSent(fn ($r) => $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === '1//test-refresh-token');
    }

    public function test_invalid_grant_marks_the_integration_revoked_and_stops_further_calls(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);
        $integration = $this->connectedIntegration(attributes: ['token_expires_at' => Clock::now()->subMinute()]);

        try {
            app(TokenManager::class)->validAccessToken($integration);
            $this->fail('Expected TokenRevokedException');
        } catch (TokenRevokedException) {
        }

        $integration->refresh();
        $this->assertSame(IntegrationStatus::Revoked, $integration->status);
        $this->assertNotNull($integration->last_error);
        $this->assertDatabaseHas('audit_logs', ['event' => 'integration.revoked', 'project_id' => $integration->project_id]);

        Http::fake();
        $this->expectException(TokenRevokedException::class);
        app(TokenManager::class)->validAccessToken($integration);
    }

    public function test_a_temporary_refresh_failure_does_not_revoke(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response('oops', 503)]);
        $integration = $this->connectedIntegration(attributes: ['token_expires_at' => Clock::now()->subMinute()]);

        try {
            app(TokenManager::class)->validAccessToken($integration);
            $this->fail('Expected GoogleApiException');
        } catch (GoogleApiException $e) {
            $this->assertTrue($e->retryable);
        }

        $this->assertSame(IntegrationStatus::Connected, $integration->refresh()->status);
    }

    public function test_the_revoked_banner_and_reconnect_button_show_in_the_ui(): void
    {
        $integration = $this->connectedIntegration();
        $integration->forceFill(['status' => IntegrationStatus::Revoked, 'last_error' => 'Google no longer accepts the saved sign-in (invalid_grant). Syncing has stopped.'])->save();

        $this->actingAs($integration->project->owner)->get(route('google.index', $integration->project))
            ->assertOk()->assertSee('Google access was revoked')->assertSee('Reconnect Google');
    }

    public function test_reconnecting_reuses_the_row_and_keeps_the_imported_data(): void
    {
        $integration = $this->connectedIntegration();
        $integration->forceFill(['status' => IntegrationStatus::Revoked])->save();
        $this->insertSearch($integration->project, [['date' => $this->day(3), 'query' => 'shoes', 'page' => 'https://example-shop.com/', 'clicks' => 1, 'impressions' => 10, 'position' => 2]]);
        $this->fakeSearch()->sites = [['id' => 'sc-domain:example-shop.com', 'type' => 'Domain', 'level' => 'siteOwner']];
        Http::fake(['oauth2.googleapis.com/token' => Http::response($this->tokenResponse(['refresh_token' => '1//NEW-REFRESH']))]);

        $this->actingAs($integration->project->owner)->get(route('google.callback', ['code' => 'c', 'state' => $this->stateFor($integration->project->owner, $integration->project)]));

        $this->assertSame(1, Integration::count());
        $integration->refresh();
        $this->assertSame(IntegrationStatus::Connected, $integration->status);
        $this->assertSame('1//NEW-REFRESH', $integration->credentials['refresh_token']);
        $this->assertNull($integration->last_error);
        $this->assertSame('sc-domain:example-shop.com', $integration->property_identifier);   // still in the account's list: kept
        $this->assertSame(1, DB::table('search_metrics')->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'integration.reconnected']);
    }

    public function test_credentials_never_appear_in_serialisation_responses_or_logs(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode($e->context);
        });
        $integration = $this->connectedIntegration(attributes: ['token_expires_at' => Clock::now()->subMinute()]);
        $owner = $integration->project->owner;

        // 1. serialisation
        $this->assertArrayNotHasKey('credentials', $integration->toArray());
        $this->assertStringNotContainsString('refresh-token', $integration->toJson());

        // 2. failing refresh (the provider echoes a secret in its error body) and a failing callback
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'server_error', 'error_description' => 'leaked 1//test-refresh-token ya29.test-access-token'], 500)]);
        try {
            app(TokenManager::class)->validAccessToken($integration);
        } catch (GoogleApiException $e) {
            $this->assertStringNotContainsString('test-refresh-token', $e->getMessage());
        }
        $this->actingAs($owner)->get(route('google.callback', ['code' => 'c', 'state' => $this->stateFor($owner, $integration->project)]))->assertRedirect();

        // 3. every page and endpoint of the module
        foreach ([route('google.index', $integration->project), route('google.status', $integration->project), route('google.data', [$integration->project, 'from' => $this->day(9), 'to' => $this->day(2)])] as $url) {
            $body = $this->actingAs($owner)->get($url)->assertOk()->getContent();
            foreach (['test-refresh-token', 'test-access-token', 'client-secret-value'] as $secret) {
                $this->assertStringNotContainsString($secret, $body);
            }
        }
        foreach ($logged as $line) {
            foreach (['test-refresh-token', 'test-access-token', 'client-secret-value', 'SECRET-ACCESS'] as $secret) {
                $this->assertStringNotContainsString($secret, $line);
            }
        }
    }
}
