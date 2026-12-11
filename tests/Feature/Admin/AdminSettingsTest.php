<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Services\Crawler\CrawlStarter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** A1.7 / FR-48 / TC-33. */
class AdminSettingsTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_super_admin_changes_a_setting_with_one_audit_row_and_resets_it(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $this->patch('/admin/settings/crawler.max_pages', ['value' => '750'])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('system_settings', ['key' => 'crawler.max_pages', 'value' => '750', 'is_secret' => 0, 'updated_by' => $admin->id]);
        $row = AuditLog::where('event', 'system_setting.changed')->sole();
        $this->assertSame($admin->id, $row->user_id);
        $this->assertSame(750, $row->new_values['value']);

        $this->get('/admin/settings')->assertOk()->assertSee('750')->assertSee('Reset to default');
        $this->delete('/admin/settings/crawler.max_pages')->assertRedirect();
        $this->assertDatabaseCount('system_settings', 0);
        $this->assertSame(1, AuditLog::where('event', 'system_setting.reset')->count());
    }

    public function test_out_of_range_value_is_rejected_and_the_allowed_range_is_shown(): void
    {
        $this->actingAs($this->superAdmin());

        $this->from('/admin/settings')->patch('/admin/settings/crawler.max_pages', ['value' => '5001'])->assertRedirect('/admin/settings');
        $this->assertDatabaseCount('system_settings', 0);
        $this->get('/admin/settings')->assertSee('Allowed: 10 to 5000', false);
        $this->patch('/admin/settings', ['group' => 'Crawler', 'values' => ['crawler.max_pages' => '5001']])->assertSessionHas('group_errors');
        $this->assertDatabaseCount('system_settings', 0);
        $this->followingRedirects()->from('/admin/settings')->patch('/admin/settings/crawler.max_pages', ['value' => '5001'])->assertSee('between 10 and 5000');
        $this->assertSame(0, AuditLog::where('event', 'system_setting.changed')->count());
    }

    public function test_unknown_and_forbidden_keys_cannot_be_written(): void
    {
        $this->actingAs($this->superAdmin());
        foreach (['crawler.respect_robots', 'crawler.allow_private_hosts', 'ai.api_key', 'nope'] as $key) {
            $this->patch("/admin/settings/$key", ['value' => 'false'])->assertNotFound();
            $this->delete("/admin/settings/$key")->assertNotFound();
        }
        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_secrets_are_not_shown_in_the_admin_ui_and_never_rendered(): void
    {
        config(['seo.ai.model' => 'm']);
        $this->actingAs($this->superAdmin())->get('/admin/settings')->assertOk()->assertDontSee('managed in .env')->assertDontSee('LLM_API_KEY=')->assertDontSee('api_key');
    }

    public function test_new_work_sees_the_change_but_a_running_crawl_keeps_its_snapshot(): void
    {
        Queue::fake();
        $project = $this->createProject();
        $starter = app(CrawlStarter::class);
        $crawl = $starter->start($project, $project->owner, ['max_pages' => 400]);
        $this->assertSame(400, $crawl->config_snapshot['max_pages']);

        $admin = $this->superAdmin();
        $this->actingAs($admin)->patch('/admin/settings/crawler.max_pages', ['value' => '50'])->assertRedirect();
        $this->get('/admin'); // the next request applies the override to config
        $this->assertSame(50, config('seo.crawler.max_pages'));
        $this->assertSame(50, $starter->pageCap($project));
        $this->assertSame(400, $crawl->fresh()->config_snapshot['max_pages']);
    }

    public function test_html_in_a_setting_value_is_escaped(): void
    {
        $this->actingAs($this->superAdmin())->patch('/admin/settings/mail.from_name', ['value' => '<b>x</b>'])->assertRedirect();
        $this->get('/admin/settings')->assertDontSee('<b>x</b>', false)->assertSee('&lt;b&gt;x&lt;/b&gt;', false);
    }
}
