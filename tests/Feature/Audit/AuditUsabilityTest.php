<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\Issue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** Module 3 testing round: back navigation, hidden internal codes, filters that apply themselves, settings validation. */
class AuditUsabilityTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    private function rule(array $project, string $code, string $query = ''): string
    {
        return "/projects/{$project[0]->id}/audit/issues/type/$code?crawl={$project[1]->id}$query";
    }

    // ------------------------------------------------------------ 2. affected pages belong to the issue type

    public function test_the_affected_pages_are_only_those_of_the_opened_issue_type(): void
    {
        $set = $this->auditedProject();
        $html = $this->actingAs($set[0]->owner)->get($this->rule($set, 'HTTP_5XX'))->assertOk()->getContent();

        $this->assertStringContainsString('audit-site.test/boom', $html);
        $this->assertStringNotContainsString('audit-site.test/gone', $html);
        $this->assertStringNotContainsString('audit-site.test/slow', $html);
    }

    public function test_every_issue_type_page_has_the_filters_including_whole_website_issues(): void
    {
        $set = $this->auditedProject();
        [$project, $crawl] = $set;
        Issue::where('crawl_id', $crawl->id)->delete();
        DB::table('issues')->insert(['crawl_id' => $crawl->id, 'project_id' => $project->id, 'rule_code' => 'SITEMAP_MISSING', 'group' => 'technical', 'severity' => 'medium',
            'status' => 'open', 'fingerprint' => sha1('s'), 'evidence' => '{"url":"https://audit-site.test/sitemap.xml"}', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($project->owner)->get($this->rule($set, 'SITEMAP_MISSING'))->assertOk()->assertSee('Affected Pages')->assertSee('sitemap.xml')
            ->assertSee('Reset Filters')->assertSee('role="search"', false)->assertSee('All Severities')->assertSee('All Statuses');
        $this->actingAs($project->owner)->get($this->rule($set, 'HTTP_5XX'))->assertSee('Reset Filters')->assertSee('role="search"', false);
        // and they work on the single row of a whole-website issue
        $this->actingAs($project->owner)->get($this->rule($set, 'SITEMAP_MISSING', '&status=ignored'))->assertSee('No issues match these filters.');
        $this->actingAs($project->owner)->get($this->rule($set, 'SITEMAP_MISSING', '&severity=medium&status=open&q=sitemap'))->assertSee('sitemap.xml');
    }

    // ------------------------------------------------------------ 3. internal codes are not shown

    public function test_internal_issue_codes_are_not_printed_in_the_interface(): void
    {
        $set = $this->auditedProject();
        [$project, $crawl] = $set;
        $codes = Issue::where('crawl_id', $crawl->id)->pluck('rule_code')->unique();
        $this->assertGreaterThan(2, $codes->count());

        $pages = [
            "/projects/{$project->id}/audit/issues?crawl={$crawl->id}",
            "/projects/{$project->id}/audit?crawl={$crawl->id}",
            $this->rule($set, 'HTTP_5XX'),
        ];
        foreach ($pages as $url) {
            $html = $this->actingAs($project->owner)->get($url)->assertOk()->getContent();
            // Visible text only: the codes may stay inside URLs and attributes, where the application needs them.
            $text = html_entity_decode(strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/si', '', $html)));
            foreach ($codes as $code) {
                $this->assertStringNotContainsString($code, $text, "$code is visible on $url");
            }
        }
    }

    // ------------------------------------------------------------ 5. filters apply themselves

    public function test_every_filter_control_submits_its_form_when_it_changes(): void
    {
        $set = $this->auditedProject();
        [$project, $crawl] = $set;

        $issues = $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues?crawl={$crawl->id}")->getContent();
        foreach (['severity', 'group', 'status', 'rule', 'change', 'q'] as $name) {
            $this->assertMatchesRegularExpression('/<(select|input)[^>]*name="'.$name.'"[^>]*onchange="this\.form\.requestSubmit\(\)"/', $issues, "$name does not apply itself");
        }
        $rule = $this->actingAs($project->owner)->get($this->rule($set, 'HTTP_5XX'))->getContent();
        foreach (['severity', 'status', 'q'] as $name) {
            $this->assertMatchesRegularExpression('/<(select|input)[^>]*name="'.$name.'"[^>]*onchange="this\.form\.requestSubmit\(\)"/', $rule, "$name does not apply itself");
        }
        // the visible button is gone; only a no-script fallback remains
        $this->assertStringContainsString('<noscript><button', $issues);
        $this->assertStringNotContainsString('Apply Filters', preg_replace('/<noscript>.*?<\/noscript>/s', '', $issues));
    }

    public function test_combined_filters_narrow_the_result(): void
    {
        $set = $this->auditedProject();
        [$project, $crawl] = $set;
        Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_5XX')->update(['status' => 'ignored']);

        $url = fn (string $q) => $this->rule($set, 'HTTP_5XX', $q);
        $this->actingAs($project->owner)->get($url('&severity=critical&status=ignored&q=boom'))->assertSee('audit-site.test/boom');
        $this->actingAs($project->owner)->get($url('&severity=critical&status=open&q=boom'))->assertSee('No issues match these filters.');
        $this->actingAs($project->owner)->get($url('&severity=critical&status=ignored&q=other'))->assertSee('No issues match these filters.');
        $this->actingAs($project->owner)->get($url('&severity=low'))->assertSee('No issues match these filters.');
        // reset: no filter keeps the row
        $this->actingAs($project->owner)->get($url(''))->assertSee('audit-site.test/boom');
    }

    // ------------------------------------------------------------ 4. layout

    public function test_the_health_score_card_is_wider_and_wraps_instead_of_squeezing(): void
    {
        [$project, $crawl] = $this->auditedProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit?crawl={$crawl->id}")->assertOk()
            ->assertSee('lg:grid-cols-5', false)->assertSee('lg:col-span-2', false)->assertSee('lg:col-span-3', false)->assertSee('flex-wrap', false);
    }

    // ------------------------------------------------------------ 6. settings validation

    public function test_invalid_input_gets_a_specific_message_per_field_and_never_nothing_changed(): void
    {
        [$project] = $this->auditedProject();

        $response = $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", [
            'title_min' => '150', 'title_max' => 'abc', 'meta_min' => '1,000', 'thin_words' => '12345', 'deep_page_depth' => '2.5', 'slow_ms' => '5',
        ]);

        $response->assertSessionHasErrors(['title_min', 'title_max', 'meta_min', 'thin_words', 'deep_page_depth', 'slow_ms']);
        $response->assertSessionMissing('success');
        $errors = session('errors')->getBag('default');
        $this->assertSame('Enter a value between 10 and 100.', $errors->first('title_min'));
        $this->assertSame('Use whole numbers only: digits without spaces, commas, decimals or letters.', $errors->first('title_max'));
        $this->assertSame('Use whole numbers only: digits without spaces, commas, decimals or letters.', $errors->first('meta_min'));
        $this->assertSame('Use at most 4 digits.', $errors->first('thin_words'));
        $this->assertSame('Enter a value between 200 and 10000.', $errors->first('slow_ms'));
        $this->assertNull($project->fresh()->settings);
        $this->assertSame(0, AuditLog::where('event', 'audit.settings_updated')->count());
    }

    public function test_the_digit_limit_and_the_numeric_range_are_separate_rules(): void
    {
        [$project] = $this->auditedProject();
        $patch = fn (array $d) => $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", $d);

        $patch(['title_min' => '1000'])->assertSessionHasErrors(['title_min' => 'Use at most 3 digits.']);   // 4 digits: too long (max 100)
        $patch(['title_min' => '101'])->assertSessionHasErrors(['title_min' => 'Enter a value between 10 and 100.']);   // 3 digits, above the range
        $patch(['title_min' => '5'])->assertSessionHasErrors(['title_min' => 'Enter a value between 10 and 100.']);
        $patch(['title_min' => '55'])->assertSessionDoesntHaveErrors();
        $this->assertSame(55, $project->fresh()->settings['audit_thresholds']['title_min'] ?? null);
    }

    public function test_array_and_odd_values_are_rejected_not_crashing(): void
    {
        [$project] = $this->auditedProject();

        foreach ([['title_min' => ['1']], ['title_min' => '-5'], ['title_min' => '+50'], ['title_min' => '1e2'], ['title_min' => '٥٠']] as $data) {
            $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", $data)->assertSessionHasErrors('title_min');
        }
    }

    public function test_the_form_marks_fields_invalid_and_limits_the_digits(): void
    {
        [$project] = $this->auditedProject();

        $html = $this->actingAs($project->owner)->from("/projects/{$project->id}/audit/settings")->followingRedirects()
            ->patch("/projects/{$project->id}/audit/settings", ['title_min' => '150', 'slow_ms' => '5'])->assertOk()->getContent();

        $this->assertStringContainsString('maxlength="3"', $html);   // title_min: 100
        $this->assertStringContainsString('maxlength="5"', $html);   // slow_ms: 10000
        $this->assertStringContainsString('inputmode="numeric"', $html);
        $this->assertStringContainsString(':aria-invalid=', $html);
        $this->assertStringContainsString('Enter a value between 10 and 100.', $html);
        $this->assertStringContainsString('Enter a value between 200 and 10000.', $html);
        $this->assertStringContainsString('value="150"', $html, 'the rejected input stays in the field so it can be corrected');
        $this->assertStringNotContainsString('type="number"', $html);
    }

    public function test_valid_changes_still_save_and_unchanged_valid_values_say_so(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => '2500'])->assertSessionHas('success');
        $this->assertSame(2500, $project->fresh()->settings['audit_thresholds']['slow_ms']);
        $this->actingAs($project->owner)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => '2500'])->assertSessionHas('success', 'Nothing changed.');
    }
}
