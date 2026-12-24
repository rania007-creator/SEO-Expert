<?php

declare(strict_types=1);

namespace Tests\Feature\Execution;

use App\Enums\ActionStatus as S;
use App\Enums\ActionType;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Project;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Execution\AdapterFactory;
use App\Services\Execution\Contracts\SiteAdapter;
use App\Services\Execution\RollbackService;
use App\Services\Execution\SiteException;
use App\Services\Execution\Support\RequestSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\ConnectsWebsite;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FakeCustomApiSite;
use Tests\TestCase;

/** The custom website API adapter (docs/CUSTOM_API.md) against a simulated website (Http::fake). */
class CustomApiAdapterTest extends TestCase
{
    use BuildsActions, ConnectsWebsite, CreatesProjects, RefreshDatabase;

    private Project $project;

    private FakeCustomApiSite $site;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->createProject();
        $this->url = 'https://'.$this->project->domain.'/products/a';
        $this->site = (new FakeCustomApiSite($this->project->domain, app(FakeHttpFetcher::class)))->add($this->url);
    }

    private function adapter(bool $signed = false, ?string $token = null): SiteAdapter
    {
        $this->site->install();

        return app(AdapterFactory::class)->make('custom_api', $this->site->base(), ['token' => $token ?? FakeCustomApiSite::TOKEN] + ($signed ? ['secret' => FakeCustomApiSite::SECRET] : []), $this->project,
            ['fields' => $this->site->fields, 'redirects' => true]);
    }

    public function test_connection_test_reads_the_info_endpoint(): void
    {
        $this->site->fields = ['title', 'meta_description'];
        $this->site->offersRedirects = false;
        $r = $this->adapter()->testConnection();

        $this->assertTrue($r->ok, $r->message);
        $this->assertSame(['meta_title_update', 'meta_description_update'], $r->details['supported']);

        $bad = $this->adapter(false, 'wrong-token-wrong-token-wrong-token')->testConnection();
        $this->assertFalse($bad->ok);
        $this->assertStringContainsString('Bearer', $bad->hints[0]);
    }

    public function test_every_request_is_signed_and_the_site_verifies_it(): void
    {
        $this->site->requireSignature = true;

        $this->assertTrue($this->adapter(true)->testConnection()->ok);
        $this->assertFalse($this->adapter(false)->testConnection()->ok);
        $this->assertSame(1, $this->site->badSignatures);
    }

    public function test_the_signature_has_a_replay_window(): void
    {
        $sig = RequestSigner::signature('s3cret', 1_000_000, 'PUT', '/seo-expert/v1/resource', '{"a":1}');

        $this->assertTrue(RequestSigner::verify('s3cret', '1000000', $sig, 'PUT', '/seo-expert/v1/resource', '{"a":1}', 1_000_200));
        $this->assertFalse(RequestSigner::verify('s3cret', '1000000', $sig, 'PUT', '/seo-expert/v1/resource', '{"a":1}', 1_000_400));
        $this->assertFalse(RequestSigner::verify('s3cret', '1000000', $sig, 'PUT', '/seo-expert/v1/resource', '{"a":2}', 1_000_200));
    }

    public function test_title_write_sends_the_expected_old_value_and_a_conflict_writes_nothing(): void
    {
        $adapter = $this->adapter();
        $change = $adapter->plan($this->makeAction($this->project, S::Approved));
        $this->assertSame(['title', 'Old title', 'New title for A'], [$change->field, $change->before, $change->after]);

        $this->site->resources[$this->url]['title'] = 'Edited';
        try {
            $adapter->write($change, $change->after, $change->before);
            $this->fail('Expected a conflict.');
        } catch (SiteException $e) {
            $this->assertSame(SiteException::CONFLICT, $e->kind);
        }
        $this->assertSame('Edited', $this->site->resources[$this->url]['title']);
    }

    public function test_unsupported_fields_are_named(): void
    {
        $this->site->fields = ['title'];
        $adapter = app(AdapterFactory::class)->make('custom_api', $this->site->base(), ['token' => FakeCustomApiSite::TOKEN], $this->project, ['fields' => ['title'], 'redirects' => false]);

        $this->assertNull($adapter->unsupportedReason(ActionType::MetaTitleUpdate));
        $this->assertStringContainsString('"canonical"', (string) $adapter->unsupportedReason(ActionType::CanonicalUpdate));
        $this->assertStringContainsString('redirects', (string) $adapter->unsupportedReason(ActionType::RedirectCreate));
    }

    public function test_a_redirect_is_created_verified_on_the_live_page_and_rolled_back(): void
    {
        $this->connectCustomApi($this->project, $this->site);
        $old = 'https://'.$this->project->domain.'/old-page';
        $a = $this->makeAction($this->project, S::Approved, ['type' => ActionType::RedirectCreate->value, 'risk_level' => 'high', 'target_ref' => $old,
            'current_value' => null, 'current_known' => false, 'proposed_value' => '/products/a']);
        $a->forceFill(['confirmed_high_risk_at' => now()])->save();
        app(FakeHttpFetcher::class)->addPage($old, '<html><body>Old</body></html>');

        ExecuteActionJob::dispatchSync($a->id);
        $a->refresh();

        $this->assertSame(S::Completed, $a->status, (string) $a->last_error);
        $this->assertSame('verified', $a->verification_status);
        $this->assertSame('/products/a', $this->site->redirects[$old]);

        $this->assertTrue(app(RollbackService::class)->rollback($a, $this->project->owner, false)->ok());
        $this->assertArrayNotHasKey($old, $this->site->redirects);
    }

    public function test_page_delete_only_unpublishes_and_can_be_restored(): void
    {
        $this->connectCustomApi($this->project, $this->site);
        $a = $this->makeAction($this->project, S::Approved, ['type' => ActionType::PageDelete->value, 'risk_level' => 'high', 'proposed_value' => '', 'current_value' => null, 'current_known' => false]);
        $a->forceFill(['confirmed_high_risk_at' => now()])->save();

        ExecuteActionJob::dispatchSync($a->id);
        $a->refresh();

        $this->assertSame(S::Completed, $a->status, (string) $a->last_error);
        $this->assertSame('unpublished', $this->site->resources[$this->url]['status']);
        $this->assertSame(['DELETE /resource'], $this->site->writes);

        $this->assertTrue(app(RollbackService::class)->rollback($a, $this->project->owner, false)->ok());
        $this->assertSame('published', $this->site->resources[$this->url]['status']);
    }

    public function test_internal_link_through_the_content_field(): void
    {
        $this->site->resources[$this->url]['content'] = '<p>Our blue shoes.</p>';
        $adapter = $this->adapter();
        $change = $adapter->plan($this->makeAction($this->project, S::Approved, ['type' => 'internal_link_add', 'proposed_value' => '<a href="/shop">blue shoes</a>']));

        $adapter->write($change, $change->after, $change->before);

        $this->assertSame('<p>Our <a href="/shop">blue shoes</a>.</p>', $this->site->resources[$this->url]['content']);
    }
}
