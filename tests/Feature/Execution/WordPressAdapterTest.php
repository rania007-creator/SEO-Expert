<?php

declare(strict_types=1);

namespace Tests\Feature\Execution;

use App\Enums\ActionStatus as S;
use App\Enums\ActionType;
use App\Models\Project;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Crawler\SsrfGuard;
use App\Services\Execution\AdapterFactory;
use App\Services\Execution\Adapters\WordPressAdapter;
use App\Services\Execution\SiteException;
use App\Services\Execution\Support\SiteHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FakeWordPressSite;
use Tests\TestCase;

/** The WordPress adapter against a simulated WordPress REST API (Http::fake). */
class WordPressAdapterTest extends TestCase
{
    use BuildsActions, CreatesProjects, RefreshDatabase;

    private Project $project;

    private FakeWordPressSite $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->createProject();
        $this->site = (new FakeWordPressSite($this->project->domain, app(FakeHttpFetcher::class)))
            ->add(10, '/products/a', ['title' => 'Shoes', 'content' => '<h1>Old heading</h1><p>Our blue shoes are here. <img src="/a.jpg"></p>', 'seo' => ['title' => 'Old title', 'description' => '', 'canonical' => '']]);
    }

    /** @param array<string, mixed> $meta */
    private function adapter(array $meta = ['plugin' => 'yoast', 'helper' => true, 'can_edit' => true, 'can_delete' => true], string $password = FakeWordPressSite::PASSWORD): WordPressAdapter
    {
        $this->site->install();

        /** @var WordPressAdapter */
        return app(AdapterFactory::class)->make('wordpress', 'https://'.$this->project->domain, ['username' => FakeWordPressSite::USER, 'password' => $password], $this->project, $meta);
    }

    private function error(callable $fn): SiteException
    {
        try {
            $fn();
        } catch (SiteException $e) {
            return $e;
        }
        $this->fail('Expected a SiteException.');
    }

    public function test_connection_test_detects_plugin_helper_and_permissions(): void
    {
        $r = $this->adapter([])->testConnection();
        $this->assertTrue($r->ok, $r->message);
        $this->assertSame(['yoast', true, true, true], [$r->details['plugin'], $r->details['helper'], $r->details['can_edit'], $r->details['can_delete']]);
        $this->assertContains('meta_title_update', $r->details['supported']);
        $this->assertNotContains('redirect_create', $r->details['supported']);

        $this->site->plugin = 'aioseo';
        $this->site->helper = false;
        $r = $this->adapter([])->testConnection();
        $this->assertTrue($r->ok);
        $this->assertNotContains('meta_title_update', $r->details['supported']);
        $this->assertCount(2, $r->hints);
    }

    public function test_connection_failures_have_clear_messages(): void
    {
        $r = $this->adapter([], 'wrong')->testConnection();
        $this->assertFalse($r->ok);
        $this->assertStringContainsString('refused the login', $r->message);
        $this->assertStringContainsString('Application Password', $r->hints[0]);

        $this->site->caps = ['edit_pages' => false, 'edit_posts' => false];
        $this->assertStringContainsString('cannot edit', $this->adapter([])->testConnection()->message);

        $this->site->failWith = 200;   // a firewall answering HTML
        $this->assertStringContainsString('did not answer with JSON', $this->adapter([])->testConnection()->message);
    }

    public function test_sites_without_pretty_permalinks_use_rest_route(): void
    {
        $this->site->plainPermalinks = true;
        $adapter = $this->adapter([]);

        $r = $adapter->testConnection();

        $this->assertTrue($r->ok, $r->message);
        $this->assertSame('plain', $r->details['rest']);
        $this->assertStringContainsString('GET / → 200', implode("\n", $adapter->requestLog()));
    }

    public function test_url_resolution_found_missing_ambiguous_and_home(): void
    {
        $a = $this->makeAction($this->project, S::Approved);
        $this->assertSame(['pages', 10], [$this->adapter()->plan($a)->resource['type'], $this->adapter()->plan($a)->resource['id']]);

        $missing = $this->makeAction($this->project, S::Approved, ['target_ref' => '/nope']);
        $this->assertSame(SiteException::NOT_FOUND, $this->error(fn () => $this->adapter()->plan($missing))->kind);

        $this->site->add(11, '/products/a', [], 'posts');
        $this->assertSame(SiteException::AMBIGUOUS, $this->error(fn () => $this->adapter()->plan($a))->kind);

        $home = $this->makeAction($this->project, S::Approved, ['target_ref' => 'https://'.$this->project->domain.'/']);
        $this->assertSame(SiteException::UNSUPPORTED, $this->error(fn () => $this->adapter()->plan($home))->kind);
    }

    public function test_seo_title_goes_through_the_helper_with_a_server_side_old_value_check(): void
    {
        $adapter = $this->adapter();
        $change = $adapter->plan($this->makeAction($this->project, S::Approved));
        $this->assertSame(['seo.title', 'Old title', 'New title for A'], [$change->field, $change->before, $change->after]);

        $this->site->items[10]['seo']['title'] = 'Someone else';
        $this->assertSame(SiteException::CONFLICT, $this->error(fn () => $adapter->write($change, $change->after, $change->before))->kind);
        $this->assertSame('Someone else', $this->site->items[10]['seo']['title']);

        $this->site->items[10]['seo']['title'] = 'Old title';
        $adapter->write($change, $change->after, $change->before);
        $this->assertSame('New title for A', $adapter->read($change));
    }

    public function test_meta_fields_need_the_helper_and_a_supported_plugin(): void
    {
        $this->assertStringContainsString('helper plugin', (string) $this->adapter(['plugin' => 'yoast', 'helper' => false, 'can_edit' => true])->unsupportedReason(ActionType::MetaTitleUpdate));
        $this->assertStringContainsString('Yoast SEO or Rank Math', (string) $this->adapter(['plugin' => 'aioseo', 'helper' => true, 'can_edit' => true])->unsupportedReason(ActionType::MetaDescriptionUpdate));
        $this->assertNull($this->adapter(['plugin' => 'rankmath', 'helper' => true, 'can_edit' => true])->unsupportedReason(ActionType::CanonicalUpdate));
    }

    public function test_internal_link_image_alt_and_heading_edit_only_their_element(): void
    {
        $adapter = $this->adapter();
        $link = $adapter->plan($this->makeAction($this->project, S::Approved, ['type' => 'internal_link_add', 'proposed_value' => '<a href="/shop/blue">blue shoes</a>']));
        $this->assertSame('<h1>Old heading</h1><p>Our <a href="/shop/blue">blue shoes</a> are here. <img src="/a.jpg"></p>', $link->after);

        $alt = $adapter->plan($this->makeAction($this->project, S::Approved, ['type' => 'image_alt_update', 'proposed_value' => 'Blue shoe']));
        $this->assertStringContainsString('<img alt="Blue shoe" src="/a.jpg">', (string) $alt->after);

        $h1 = $adapter->plan($this->makeAction($this->project, S::Approved, ['type' => 'heading_update', 'proposed_value' => 'New heading']));
        $this->assertSame(['content', '<h1>New heading</h1>'], [$h1->field, substr((string) $h1->after, 0, 20)]);

        $adapter->write($link, $link->after, $link->before);
        $this->assertSame($link->after, $this->site->items[10]['content']);
    }

    public function test_heading_uses_the_post_title_only_when_it_is_the_h1_seen_at_approval(): void
    {
        $this->site->items[10]['content'] = '<p>No heading in the body.</p>';
        $adapter = $this->adapter();

        $ok = $adapter->plan($this->makeAction($this->project, S::Approved, ['type' => 'heading_update', 'current_value' => 'Shoes', 'proposed_value' => 'Blue shoes']));
        $this->assertSame(['title', 'Shoes', 'Blue shoes'], [$ok->field, $ok->before, $ok->after]);

        $unclear = $this->makeAction($this->project, S::Approved, ['type' => 'heading_update', 'current_value' => 'Something else', 'proposed_value' => 'Blue shoes']);
        $this->assertSame(SiteException::AMBIGUOUS, $this->error(fn () => $adapter->plan($unclear))->kind);
    }

    public function test_slug_change_and_trash_restore(): void
    {
        $adapter = $this->adapter();
        $slug = $adapter->plan($this->makeAction($this->project, S::Approved, ['type' => 'url_slug_change', 'risk_level' => 'high', 'proposed_value' => '/products/Blue Shoes 2026/']));
        $this->assertSame(['slug', 'a', 'blue-shoes-2026'], [$slug->field, $slug->before, $slug->after]);

        $delete = $adapter->plan($this->makeAction($this->project, S::Approved, ['type' => 'page_delete', 'risk_level' => 'high', 'proposed_value' => '']));
        $adapter->write($delete, 'trash', 'publish');
        $this->assertSame('trash', $this->site->items[10]['status']);
        $this->assertSame(['DELETE /wp-json/wp/v2/pages/10'], $this->site->writes);
        $adapter->write($delete, 'publish', 'trash');
        $this->assertSame('publish', $this->site->items[10]['status']);
    }

    public function test_unsupported_types_are_refused_with_a_reason(): void
    {
        $adapter = $this->adapter();
        foreach ([ActionType::RedirectCreate, ActionType::ContentUpdate, ActionType::ManualTask] as $type) {
            $this->assertNotNull($adapter->unsupportedReason($type), $type->value);
        }
        $this->assertNotNull($this->adapter(['plugin' => 'yoast', 'helper' => true, 'can_edit' => true, 'can_delete' => false])->unsupportedReason(ActionType::PageDelete));
    }

    public function test_http_errors_map_to_clear_kinds(): void
    {
        foreach ([403 => SiteException::FORBIDDEN, 404 => SiteException::NOT_FOUND, 429 => SiteException::RATE_LIMITED, 500 => SiteException::SERVER, 503 => SiteException::SERVER] as $status => $kind) {
            $this->site->failWith = $status;
            $e = $this->error(fn () => $this->adapter()->plan($this->makeAction($this->project, S::Approved)));
            $this->assertSame($kind, $e->kind, (string) $status);
            $this->assertSame($kind !== SiteException::FORBIDDEN && $kind !== SiteException::NOT_FOUND, $e->temporary());
        }
    }

    public function test_requests_only_go_to_the_verified_domain_over_https(): void
    {
        $this->assertTrue(SiteHttp::allowedAddress('https://www.'.$this->project->domain.'/x', $this->project->domain));
        $this->assertFalse(SiteHttp::allowedAddress('http://'.$this->project->domain, $this->project->domain));
        $this->assertFalse(SiteHttp::allowedAddress('https://evil.test', $this->project->domain));
        $this->assertFalse(SiteHttp::allowedAddress('https://user:pass@'.$this->project->domain, $this->project->domain));

        $http = new SiteHttp(app(SsrfGuard::class), 'https://'.$this->project->domain, $this->project->domain);
        $this->assertSame(SiteException::UNSAFE, $this->error(fn () => $http->get('https://evil.test/wp-json/'))->kind);
    }
}
