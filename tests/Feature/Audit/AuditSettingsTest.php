<?php

namespace Tests\Feature\Audit;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Issue;
use App\Services\Audit\AuditRunner;
use App\Services\Audit\CrawlContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** M3.9: a small whitelist of thresholds can be overridden per project (validated, audited, applied by the next audit). */
class AuditSettingsTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    public function test_the_settings_page_shows_defaults_and_current_overrides(): void
    {
        [$project] = $this->auditedProject();
        $project->update(['settings' => ['auto_recrawl' => 'weekly', 'audit_thresholds' => ['slow_ms' => 3000]]]);

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/settings")->assertOk()
            ->assertSee('Thresholds')->assertSee('Slow response limit')->assertSee('value="3000"', false)->assertSee('Default: 1500', false);
    }

    public function test_saving_stores_only_values_that_differ_and_keeps_other_settings(): void
    {
        [$project] = $this->auditedProject();
        $project->update(['settings' => ['auto_recrawl' => 'weekly']]);

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => 3000, 'title_min' => 30, 'thin_words' => '', 'deep_page_depth' => 6])
            ->assertRedirect("/projects/{$project->id}/audit/settings")->assertSessionHas('success');

        $settings = $project->fresh()->settings;
        $this->assertSame(['slow_ms' => 3000, 'deep_page_depth' => 6], $settings['audit_thresholds']);
        $this->assertSame('weekly', $settings['auto_recrawl'], 'other project settings are untouched');
        $log = AuditLog::where('event', 'audit.settings_updated')->get();
        $this->assertCount(1, $log);
        $this->assertSame(['slow_ms' => 3000, 'deep_page_depth' => 6], $log[0]->new_values);
    }

    public function test_blank_values_reset_to_the_default(): void
    {
        [$project] = $this->auditedProject();
        $project->update(['settings' => ['audit_thresholds' => ['slow_ms' => 3000, 'thin_words' => 500]]]);

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => '', 'thin_words' => 500]);

        $this->assertSame(['thin_words' => 500], $project->fresh()->settings['audit_thresholds']);

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['thin_words' => '']);
        $this->assertNull($project->fresh()->settings);
    }

    public function test_saving_the_same_values_changes_nothing_and_writes_no_audit_event(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => 1500])->assertSessionHas('success', 'Nothing changed.');

        $this->assertSame(0, AuditLog::where('event', 'audit.settings_updated')->count());
    }

    public function test_values_are_validated_against_their_range(): void
    {
        [$project] = $this->auditedProject();
        $bad = ['slow_ms' => 199, 'title_max' => 'abc', 'thin_words' => 2001, 'deep_page_depth' => 0, 'large_html_kb' => 10241, 'meta_min' => -5, 'title_min' => 1.5];

        $response = $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", $bad);

        $response->assertSessionHasErrors(array_keys($bad));
        $this->assertNull($project->fresh()->settings);
        $this->assertSame(0, AuditLog::where('event', 'audit.settings_updated')->count());
    }

    public function test_minimum_must_stay_below_maximum_including_defaults(): void
    {
        [$project] = $this->auditedProject();

        // title_max default is 60: a minimum of 70 would exceed it
        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['title_min' => 70])->assertSessionHasErrors('title_min');
        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['meta_max' => 60])->assertSessionHasErrors('meta_min');
        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['title_min' => 40, 'title_max' => 40])->assertSessionHasErrors('title_min');
        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['title_min' => 40, 'title_max' => 80])->assertSessionDoesntHaveErrors();
        $this->assertEquals(['title_min' => 40, 'title_max' => 80], $project->fresh()->settings['audit_thresholds']);
    }

    public function test_unknown_keys_cannot_be_stored(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => 2000, 'max_h1' => 5, 'auto_recrawl' => 'monthly', 'rules' => ['x' => 1], 'weights' => 5]);

        $this->assertSame(['audit_thresholds' => ['slow_ms' => 2000]], $project->fresh()->settings);
    }

    public function test_the_next_audit_uses_the_project_thresholds(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $this->addPage($crawl, '/medium', ['depth' => 3, 'canonical_url' => $project->base_url.'/medium']);
        $this->assertSame(0, Issue::where('crawl_id', $crawl->id)->where('rule_code', 'DEEP_PAGE')->where('evidence->url', $project->base_url.'/medium')->count());

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['deep_page_depth' => 2]);
        app(AuditRunner::class)->run($crawl->fresh());

        $this->assertSame(1, Issue::where('crawl_id', $crawl->id)->where('rule_code', 'DEEP_PAGE')->where('evidence->url', $project->base_url.'/medium')->count());
    }

    public function test_thresholds_for_a_project_merge_with_the_defaults_and_ignore_junk(): void
    {
        [$project] = $this->auditedProject();
        $project->update(['settings' => ['audit_thresholds' => ['slow_ms' => 2500, 'max_h1' => 9, 'thin_words' => 'lots']]]);

        $values = CrawlContext::thresholdsFor($project->fresh());

        $this->assertSame(2500, $values['slow_ms']);
        $this->assertSame(1, $values['max_h1'], 'not on the whitelist');
        $this->assertSame(300, $values['thin_words'], 'not numeric');
        $this->assertSame(4, $values['deep_page_depth']);
    }

    public function test_the_settings_link_is_shown_to_managers_only(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($this->userWithRole($project, Role::SeoManager))->get("/projects/{$project->id}/audit")->assertSee('Audit Settings');
        $this->actingAs($this->userWithRole($project, Role::Editor))->get("/projects/{$project->id}/audit")->assertDontSee('Audit Settings');
    }
}
