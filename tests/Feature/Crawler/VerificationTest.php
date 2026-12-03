<?php

namespace Tests\Feature\Crawler;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\VerificationMethod;
use App\Exceptions\CrawlNotAllowedException;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use App\Services\Crawler\CrawlStarter;
use App\Services\Crawler\FetchResult;
use App\Services\Crawler\WebsiteVerifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CrawlsFixtureSite;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** M2.11 / UC-02: ownership proof by meta tag or file, one verified project per domain, monthly re-check. */
class VerificationTest extends TestCase
{
    use CrawlsFixtureSite, CreatesProjects, RefreshDatabase;

    private function unverified(string $domain = 'mysite.com'): Project
    {
        return $this->createProject(verified: false, attributes: ['domain' => $domain, 'base_url' => 'https://'.$domain, 'verification_token' => 'tok_'.str_repeat('a', 36)]);
    }

    private function homeWithTag(Project $project, ?string $token = null): void
    {
        $tag = '<meta name="seo-expert-verification" content="'.($token ?? $project->verification_token).'">';
        $this->fake()->addPage($project->base_url.'/', "<html><head><title>Home</title>$tag</head><body>hi</body></html>");
    }

    private function verifyAs($user, Project $project, string $method)
    {
        return $this->actingAs($user)->post("/projects/{$project->id}/verify", ['method' => $method]);
    }

    public function test_tc06_verification_by_meta_tag(): void
    {
        $project = $this->unverified();
        $this->homeWithTag($project);

        $this->verifyAs($project->owner, $project, 'meta_tag')->assertRedirect(route('projects.edit', $project).'#verification')->assertSessionHas('success');

        $project->refresh();
        $this->assertTrue($project->isVerified());
        $this->assertSame(VerificationMethod::MetaTag, $project->verification_method);
        $this->assertSame('mysite.com', $project->verified_domain);
        $this->assertNotNull($project->verification_checked_at);
    }

    public function test_tc06_verification_by_file(): void
    {
        $project = $this->unverified();
        $this->fake()->addPage($project->base_url.'/seo-expert-verification-'.$project->verification_token.'.txt', $project->verification_token."\n", headers: ['content-type' => 'text/plain']);

        $this->verifyAs($project->owner, $project, 'file')->assertSessionHas('success');

        $this->assertSame(VerificationMethod::File, $project->refresh()->verification_method);
        $this->assertTrue($project->isVerified());
    }

    public function test_the_meta_tag_name_is_case_insensitive_and_spacing_in_the_token_is_tolerated(): void
    {
        $project = $this->unverified();
        $this->fake()->addPage($project->base_url.'/', '<html><head><META NAME="SEO-Expert-Verification" CONTENT="  '.$project->verification_token.'  "></head></html>');

        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('success');
    }

    public function test_a_wrong_or_missing_token_does_not_verify(): void
    {
        $project = $this->unverified();
        $this->homeWithTag($project, 'some-other-token');

        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('error');

        $this->assertFalse($project->refresh()->isVerified());
        $this->assertNull($project->verified_domain);

        $this->fake()->addPage($project->base_url.'/', '<html><head><title>No tag</title></head></html>');
        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('error', fn ($m) => str_contains($m, 'was not found'));
    }

    public function test_a_verification_file_with_other_content_or_missing_does_not_verify(): void
    {
        $project = $this->unverified();
        $file = $project->base_url.'/seo-expert-verification-'.$project->verification_token.'.txt';

        $this->verifyAs($project->owner, $project, 'file')->assertSessionHas('error', fn ($m) => str_contains($m, 'not found'));

        $this->fake()->addPage($file, 'wrong content');
        $this->verifyAs($project->owner, $project, 'file')->assertSessionHas('error', fn ($m) => str_contains($m, 'does not match'));

        $this->fake()->addPage($file, $project->verification_token.' and more words');
        $this->verifyAs($project->owner, $project, 'file')->assertSessionHas('error');
        $this->assertFalse($project->refresh()->isVerified());
    }

    public function test_a_tag_on_the_wrong_page_does_not_count_for_the_file_method(): void
    {
        $project = $this->unverified();
        $this->homeWithTag($project);

        $this->verifyAs($project->owner, $project, 'file')->assertSessionHas('error');
    }

    public function test_the_proof_is_followed_across_the_apex_to_www_redirect_but_not_to_another_domain(): void
    {
        $project = $this->unverified();
        $this->fake()->addRedirect($project->base_url.'/', 'https://www.mysite.com/');
        $this->fake()->addPage('https://www.mysite.com/', '<html><head><meta name="seo-expert-verification" content="'.$project->verification_token.'"></head></html>');
        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('success');

        $other = $this->unverified('another.com');
        $this->fake()->addRedirect($other->base_url.'/', 'https://not-mine.org/');
        $this->fake()->addPage('https://not-mine.org/', '<html><head><meta name="seo-expert-verification" content="'.$other->verification_token.'"></head></html>');
        $this->verifyAs($other->owner, $other, 'meta_tag')->assertSessionHas('error', fn ($m) => str_contains($m, 'redirects to a different domain'));
        $this->assertFalse($this->fake()->wasRequested('https://not-mine.org/'));
    }

    public function test_an_unreachable_or_failing_site_gives_a_helpful_message(): void
    {
        $project = $this->unverified();

        $this->fake()->addError($project->base_url.'/', FetchResult::ERR_TIMEOUT);
        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('error', fn ($m) => str_contains($m, 'could not be reached'));

        $this->fake()->addPage($project->base_url.'/', 'down', 503);
        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('error', fn ($m) => str_contains($m, 'HTTP 503'));
        $this->assertFalse($project->refresh()->isVerified());
    }

    public function test_tc25_a_domain_that_resolves_to_a_private_address_is_rejected_without_any_request(): void
    {
        $fake = $this->resolveHostsTo(['10.0.0.5']);
        $project = $this->unverified('intranet-lookalike.com');
        $fake->addPage($project->base_url.'/', '<meta name="seo-expert-verification" content="'.$project->verification_token.'">');

        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('error', fn ($m) => str_contains($m, 'private or reserved'));

        $this->assertSame(0, $fake->requestCount());
        $this->assertFalse($project->refresh()->isVerified());
    }

    public function test_tc25_a_crawl_cannot_be_started_for_a_private_address(): void
    {
        $this->resolveHostsTo(['127.0.0.1']);
        $project = $this->createProject(attributes: ['domain' => 'looks-public.com', 'base_url' => 'https://looks-public.com']);
        Queue::fake();

        try {
            app(CrawlStarter::class)->start($project, null, []);
            $this->fail('expected the crawl to be refused');
        } catch (CrawlNotAllowedException $e) {
            $this->assertStringContainsString('private or reserved', $e->getMessage());
        }
        $this->assertSame(0, $project->crawls()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_domain_can_be_verified_by_only_one_project_at_a_time(): void
    {
        $first = $this->unverified();
        $this->homeWithTag($first);
        $this->verifyAs($first->owner, $first, 'meta_tag')->assertSessionHas('success');

        $second = $this->unverified();   // different owner, same domain
        $this->fake()->addPage($second->base_url.'/', '<meta name="seo-expert-verification" content="'.$second->verification_token.'">');
        $this->verifyAs($second->owner, $second, 'meta_tag')->assertSessionHas('error', fn ($m) => str_contains($m, 'already verified by another project'));

        $this->assertFalse($second->refresh()->isVerified());
        $this->assertTrue($first->refresh()->isVerified());
    }

    public function test_the_database_itself_refuses_two_verified_projects_for_one_domain(): void
    {
        $this->createProject(attributes: ['domain' => 'dup.com', 'base_url' => 'https://dup.com']);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createProject(attributes: ['domain' => 'dup.com', 'base_url' => 'https://dup.com']);
    }

    public function test_a_domain_is_free_again_when_the_first_project_loses_its_verification(): void
    {
        $first = $this->createProject(attributes: ['domain' => 'shared.com', 'base_url' => 'https://shared.com']);
        $first->forceFill(['status' => ProjectStatus::Unverified])->save();

        $this->assertNull($first->refresh()->verified_domain);
        $second = $this->createProject(attributes: ['domain' => 'shared.com', 'base_url' => 'https://shared.com']);
        $this->assertSame('shared.com', $second->verified_domain);
    }

    public function test_changing_the_domain_clears_the_verification(): void
    {
        $project = $this->createProject(attributes: ['domain' => 'old-domain.com', 'base_url' => 'https://old-domain.com']);
        $token = $project->verification_token;

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/settings", [
            'name' => $project->name, 'website' => 'https://new-domain.com', 'business_type' => 'blog',
        ])->assertRedirect();

        $project->refresh();
        $this->assertSame('new-domain.com', $project->domain);
        $this->assertFalse($project->isVerified());
        $this->assertNull($project->verified_at);
        $this->assertNull($project->verified_domain);
        $this->assertNotSame($token, $project->verification_token, 'a new token for the new domain');
    }

    public function test_the_verification_token_is_long_and_random(): void
    {
        $tokens = [];
        foreach (range(1, 5) as $i) {
            $owner = User::factory()->create();
            $this->actingAs($owner)->post('/projects', ['name' => "P$i", 'website' => "https://site-$i.com", 'business_type' => 'blog']);
            $tokens[] = Project::where('owner_id', $owner->id)->value('verification_token');
        }

        foreach ($tokens as $token) {
            $this->assertGreaterThanOrEqual(32, strlen($token));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/', $token);
        }
        $this->assertCount(5, array_unique($tokens));
    }

    public function test_only_the_owner_can_verify_and_the_method_is_validated(): void
    {
        $project = $this->unverified();
        $this->homeWithTag($project);
        $manager = $this->userWithRole($project, Role::SeoManager);

        $this->verifyAs($manager, $project, 'meta_tag')->assertForbidden();
        $this->assertFalse($project->refresh()->isVerified());

        $this->verifyAs($project->owner, $project, 'dns_txt')->assertSessionHasErrors('method');
        $this->verifyAs($project->owner, $project, '')->assertSessionHasErrors('method');
    }

    public function test_the_settings_page_shows_the_token_and_both_methods_to_the_owner(): void
    {
        $project = $this->unverified();

        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}/settings")->assertOk()->getContent();

        $this->assertStringContainsString($project->verification_token, $html);
        $this->assertStringContainsString('name="seo-expert-verification"', str_replace('&quot;', '"', html_entity_decode($html)));
        $this->assertStringContainsString("seo-expert-verification-{$project->verification_token}.txt", $html);
        $this->assertStringContainsString('Verify now', $html);
    }

    public function test_audit_events_for_verification(): void
    {
        $project = $this->unverified();
        $this->verifyAs($project->owner, $project, 'meta_tag');                // fails: no tag
        $this->homeWithTag($project);
        $this->verifyAs($project->owner, $project, 'meta_tag');                // succeeds

        $failed = AuditLog::where('event', 'website.verification_failed')->sole();
        $this->assertSame($project->id, $failed->project_id);
        $this->assertSame($project->owner_id, $failed->user_id);
        $this->assertSame('meta_tag', $failed->new_values['method']);
        $this->assertNotEmpty($failed->new_values['reason']);

        $verified = AuditLog::where('event', 'website.verified')->sole();
        $this->assertSame('mysite.com', $verified->new_values['domain']);
        $this->assertSame($project->owner_id, $verified->user_id);
    }

    // ---- monthly re-verification ------------------------------------------------------------------------

    public function test_recheck_keeps_a_project_whose_proof_is_still_there(): void
    {
        $project = $this->unverified();
        $this->homeWithTag($project);
        $project->forceFill(['verified_at' => now()->subMonth(), 'verification_method' => VerificationMethod::MetaTag])->save();

        $this->artisan('verification:recheck')->expectsOutputToContain('1 still verified')->assertSuccessful();

        $project->refresh();
        $this->assertTrue($project->isVerified());
        $this->assertNotNull($project->verification_checked_at);
    }

    public function test_recheck_unverifies_a_project_whose_proof_disappeared_and_blocks_crawls(): void
    {
        $project = $this->createProject(attributes: ['domain' => 'lost-proof.com', 'base_url' => 'https://lost-proof.com']);
        $this->fake()->addPage($project->base_url.'/', '<html><head><title>The tag was removed</title></head></html>');

        $this->artisan('verification:recheck')->expectsOutputToContain('1 lost verification')->assertSuccessful();

        $project->refresh();
        $this->assertSame(ProjectStatus::Unverified, $project->status);
        $this->assertFalse($project->isVerified());
        $this->assertNull($project->verified_domain);
        $event = AuditLog::where('event', 'website.unverified')->sole();
        $this->assertSame($project->id, $event->project_id);
        $this->assertSame('unverified', $event->new_values['status']);

        $this->expectException(CrawlNotAllowedException::class);
        Queue::fake();
        app(CrawlStarter::class)->start($project, $project->owner, []);
    }

    public function test_a_lost_verification_also_blocks_the_crawl_routes(): void
    {
        $project = $this->createProject(attributes: ['domain' => 'lost2.com', 'base_url' => 'https://lost2.com']);
        $project->forceFill(['status' => ProjectStatus::Unverified])->save();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 10, 'max_depth' => 2])->assertForbidden();
        $this->assertSame(0, $project->crawls()->count());
    }

    public function test_recheck_does_not_unverify_when_the_site_is_only_down(): void
    {
        $project = $this->createProject(attributes: ['domain' => 'flaky.com', 'base_url' => 'https://flaky.com']);
        $this->fake()->addError($project->base_url.'/', FetchResult::ERR_TIMEOUT);

        $this->artisan('verification:recheck')->expectsOutputToContain('1 could not be checked')->assertSuccessful();

        $this->assertTrue($project->refresh()->isVerified());
        $this->assertSame(0, AuditLog::where('event', 'website.unverified')->count());
    }

    public function test_recheck_can_be_limited_to_one_project_and_skips_unverified_ones(): void
    {
        $a = $this->createProject(attributes: ['domain' => 'a-site.com', 'base_url' => 'https://a-site.com']);
        $b = $this->createProject(attributes: ['domain' => 'b-site.com', 'base_url' => 'https://b-site.com']);
        $this->unverified('c-site.com');
        $this->fake()->addPage('https://a-site.com/', '<html></html>');
        $this->fake()->addPage('https://b-site.com/', '<html></html>');

        $this->artisan("verification:recheck --project={$a->id}")->expectsOutputToContain('Checked 1 project')->assertSuccessful();

        $this->assertSame(ProjectStatus::Unverified, $a->refresh()->status);
        $this->assertTrue($b->refresh()->isVerified());
    }

    public function test_a_project_can_be_verified_again_after_it_was_unverified(): void
    {
        $project = $this->createProject(attributes: ['domain' => 'comeback.com', 'base_url' => 'https://comeback.com']);
        $project->forceFill(['status' => ProjectStatus::Unverified])->save();
        $this->homeWithTag($project);

        $this->verifyAs($project->owner, $project, 'meta_tag')->assertSessionHas('success');

        $project->refresh();
        $this->assertSame(ProjectStatus::Active, $project->status);
        $this->assertTrue($project->isVerified());
        $this->assertSame('comeback.com', $project->verified_domain);
    }

    public function test_the_verifier_exposes_the_snippets_it_checks_for(): void
    {
        $project = $this->unverified();

        $this->assertSame('<meta name="seo-expert-verification" content="'.$project->verification_token.'">', WebsiteVerifier::metaTag($project));
        $this->assertSame('seo-expert-verification-'.$project->verification_token.'.txt', WebsiteVerifier::fileName($project));
    }
}
