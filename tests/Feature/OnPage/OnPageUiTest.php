<?php

namespace Tests\Feature\OnPage;

use App\Enums\Role;
use App\Http\Controllers\Audit\OnPageExportController;
use App\Models\AuditLog;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use App\Models\User;
use App\Services\Audit\AuditRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAuditData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** M4.8 / M4.9: the On-Page tab, the page checklist, the target keyword, the CSV export and the integration with the audit. */
class OnPageUiTest extends TestCase
{
    use BuildsAuditData, CreatesProjects, RefreshDatabase;

    /** @return array{0: Project, 1: Crawl} */
    private function audited(array $pages = [], array $keywords = []): array
    {
        // Page keywords live in the project settings (by address hash) and are copied onto the pages by every audit run.
        $map = [];
        foreach ($keywords as $path => $keyword) {
            $map[sha1('https://audit-site.test'.$path)] = $keyword;
        }
        $project = $this->createProject(attributes: ['domain' => 'audit-site.test', 'base_url' => 'https://audit-site.test', 'settings' => $map === [] ? null : ['page_keywords' => $map]]);
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/', ['depth' => 0, 'canonical_url' => $project->base_url.'/']);
        $this->addPage($crawl, '/no-title', ['title' => null, 'h1_count' => 0, 'h1' => []]);
        $this->addPage($crawl, '/thin', ['word_count' => 40, 'title' => 'Thin page that has very few words on it']);
        foreach ($pages as $path => $attributes) {
            $this->addPage($crawl, $path, $attributes);
        }
        app(AuditRunner::class)->run($crawl);

        return [$project, $crawl->refresh()];
    }

    /** A second, unrelated verified project with one audited crawl. */
    private function audited2(): array
    {
        $project = $this->createProject(attributes: ['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/', ['depth' => 0]);
        app(AuditRunner::class)->run($crawl);

        return [$project, $crawl->refresh()];
    }

    private function url(Project $project, string $path = '', array $query = []): string
    {
        $base = str_starts_with($path, '/crawls/') ? "/projects/{$project->id}/audit" : "/projects/{$project->id}/audit/onpage";

        return $base.$path.($query ? '?'.http_build_query($query) : '');
    }

    private function pageOf(Crawl $crawl, string $path): Page
    {
        return Page::where('crawl_id', $crawl->id)->where('url', $crawl->project->base_url.$path)->firstOrFail();
    }

    public function test_the_tab_lists_pages_with_scores_lowest_first_and_the_summary(): void
    {
        [$project, $crawl] = $this->audited();

        $response = $this->actingAs($project->owner)->get($this->url($project, '', ['crawl' => $crawl->id]))->assertOk()
            ->assertSee('On-Page SEO')->assertSee('On-Page Score')->assertSee('Content Score')->assertSee('Page Score Distribution')
            ->assertSee('/no-title')->assertSee('(no title)')->assertSee('Missing');

        $urls = $response->viewData('pages')->pluck('url')->all();
        $this->assertSame($project->base_url.'/no-title', $urls[0], 'the page with the most problems is listed first');
        $this->assertNotNull($this->pageOf($crawl, '/no-title')->seo_score);
    }

    public function test_the_overview_shows_the_five_parts_and_the_tab_exists(): void
    {
        [$project, $crawl] = $this->audited();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit?crawl={$crawl->id}")->assertOk()
            ->assertSee('On-Page')->assertSee('Authority')->assertSee('Not available yet')->assertSee('On-Page Scores')->assertSee('Open On-Page analysis')
            ->assertSee(route('onpage.index', [$project, 'crawl' => $crawl->id]), false);
        $this->assertNotNull($crawl->score->on_page);
        $this->assertNotNull($crawl->score->content);
        $this->assertNull($crawl->score->authority);
        $this->assertSame(3, $crawl->siteFact('onpage')['analysed']);
    }

    public function test_filters_search_sort_and_pagination(): void
    {
        $extra = [];
        for ($i = 1; $i <= 30; $i++) {
            $extra["/bulk-$i"] = [];
        }
        [$project, $crawl] = $this->audited($extra);
        $get = fn (array $q) => $this->actingAs($project->owner)->get($this->url($project, '', ['crawl' => $crawl->id] + $q))->assertOk();

        $this->assertCount(25, $get([])->viewData('pages')->items());
        $this->assertSame(33, $get([])->viewData('pages')->total());
        $this->assertCount(8, $get(['page' => 2])->viewData('pages')->items());

        $this->assertSame([$project->base_url.'/no-title'], $get(['issue' => 'missing_title'])->viewData('pages')->pluck('url')->all());
        $this->assertSame([$project->base_url.'/no-title'], $get(['issue' => 'no_h1'])->viewData('pages')->pluck('url')->all());
        $this->assertSame([$project->base_url.'/thin'], $get(['issue' => 'thin'])->viewData('pages')->pluck('url')->all());
        $this->assertSame([$project->base_url.'/thin'], $get(['q' => 'thin'])->viewData('pages')->pluck('url')->all());
        $this->assertSame([$project->base_url.'/thin'], $get(['q' => 'very few words'])->viewData('pages')->pluck('url')->all(), 'search also looks at the title');

        $sorted = $get(['sort' => 'word_count', 'dir' => 'asc'])->viewData('pages')->pluck('word_count')->all();
        $this->assertSame(40, $sorted[0]);
        $this->assertSame(33, $get(['sort' => 'DROP TABLE', 'dir' => 'sideways', 'issue' => 'nope', 'score' => 'x'])->viewData('pages')->total(), 'unknown values are ignored');
    }

    public function test_score_band_and_keyword_filters(): void
    {
        [$project, $crawl] = $this->audited(['/kw' => [], '/awful' => ['title' => null, 'meta_description' => null, 'h1_count' => 0, 'h1' => [], 'word_count' => 10, 'has_viewport' => false, 'is_indexable' => false,
            'inbound_links' => 0, 'schema_types' => [], 'headings' => null, 'canonical_url' => 'https://elsewhere.test/']], ['/kw' => 'my keyword']);
        $get = fn (array $q) => $this->actingAs($project->owner)->get($this->url($project, '', ['crawl' => $crawl->id] + $q))->assertOk()->viewData('pages');

        $this->assertSame([$project->base_url.'/kw'], $get(['keyword' => 'yes'])->pluck('url')->all());
        $this->assertSame(4, $get(['keyword' => 'no'])->total());
        $poor = $get(['score' => 'poor'])->pluck('seo_score')->all();
        $this->assertNotEmpty($poor);
        $this->assertLessThan(50, max($poor));
        foreach ($get(['score' => 'good'])->pluck('seo_score')->all() as $score) {
            $this->assertGreaterThanOrEqual(80, $score);
        }
    }

    public function test_the_list_runs_a_fixed_number_of_queries_whatever_the_row_count(): void
    {
        [$few, $fewCrawl] = $this->audited(['/a' => [], '/b' => []]);
        $extra = [];
        for ($i = 1; $i <= 24; $i++) {
            $extra["/many-$i"] = [];
        }
        $project = $this->createProject(attributes: ['domain' => 'many-site.test', 'base_url' => 'https://many-site.test']);
        $crawl = $this->completedCrawl($project);
        foreach ($extra as $path => $attributes) {
            $this->addPage($crawl, $path, $attributes);
        }
        app(AuditRunner::class)->run($crawl);

        $count = function (Project $p, Crawl $c) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($p->owner)->get($this->url($p, '', ['crawl' => $c->id]))->assertOk();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count($few, $fewCrawl), $count($project, $crawl), 'no query per row');
    }

    public function test_the_page_detail_shows_the_checklist_outline_images_and_partner_pages(): void
    {
        [$project, $crawl] = $this->audited([
            '/dup-a' => ['title' => 'Duplicated title for two different pages', 'content_hash' => sha1('d'), 'headings' => [['level' => 1, 'text' => 'Main'], ['level' => 3, 'text' => 'Skipped']]],
            '/dup-b' => ['title' => 'Duplicated title for two different pages', 'content_hash' => sha1('d')],
        ]);
        $page = $this->pageOf($crawl, '/dup-a');
        DB::table('page_images')->insert(['page_id' => $page->id, 'src' => 'https://x.test/a.jpg', 'alt' => null, 'has_alt' => false, 'width' => null, 'height' => null]);

        $this->actingAs($project->owner)->get($this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}"))->assertOk()
            ->assertSee('Page SEO Checklist')->assertSee('SEO Checklist')->assertSee('Title length')->assertSee('Title is unique')->assertSee('Heading outline')
            ->assertSee('Skipped')->assertSee('Content Depth')->assertSee('Duplicate and Similar Pages')->assertSee('/dup-b')->assertSee('Identical text')
            ->assertSee('https://x.test/a.jpg')->assertSee('Missing')->assertSee('Suggested fix')->assertSee('Target Keyword')->assertSee('Save keyword');
    }

    public function test_the_checklist_matches_the_stored_page_facts(): void
    {
        [$project, $crawl] = $this->audited();
        $page = $this->pageOf($crawl, '/no-title');

        $response = $this->actingAs($project->owner)->get($this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}"))->assertOk();
        $checks = collect($response->viewData('checks'))->keyBy('key');

        $this->assertSame('fail', $checks['title_length']['status']);
        $this->assertSame('fail', $checks['h1']['status']);
        $this->assertSame($page->seo_score, $response->viewData('score'));
    }

    public function test_foreign_ids_and_non_html_pages_are_404(): void
    {
        [$project, $crawl] = $this->audited(['/file.pdf' => ['content_type' => 'application/pdf']]);
        $pdf = $this->pageOf($crawl, '/file.pdf');
        $page = $this->pageOf($crawl, '/thin');
        [$other, $otherCrawl] = $this->audited2();
        $foreign = Page::where('crawl_id', $otherCrawl->id)->first();

        $owner = $this->actingAs($project->owner);
        $owner->get($this->url($project, "/crawls/{$crawl->id}/onpage/{$pdf->id}"))->assertNotFound();
        $owner->get($this->url($project, "/crawls/{$crawl->id}/onpage/{$foreign->id}"))->assertNotFound();
        $owner->get($this->url($project, "/crawls/{$otherCrawl->id}/onpage/{$foreign->id}"))->assertNotFound();
        $owner->patch($this->url($project, "/crawls/{$crawl->id}/onpage/{$foreign->id}/keyword"), ['keyword' => 'x y'])->assertNotFound();
        $this->actingAs($other->owner)->get($this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}"))->assertNotFound();
        $owner->get($this->url($project, '', ['crawl' => $otherCrawl->id]))->assertNotFound();
        $owner->get($this->url($project, '', ['crawl' => 'abc']))->assertNotFound();
        $this->assertNull($foreign->fresh()->target_keyword);
    }

    public function test_crawled_text_is_escaped_and_long_values_are_truncated(): void
    {
        $evil = '<script>alert("xss")</script>';
        [$project, $crawl] = $this->audited(['/evil' => [
            'title' => $evil.str_repeat('x', 400), 'meta_description' => $evil, 'h1' => [$evil], 'h1_count' => 1,
            'headings' => [['level' => 1, 'text' => $evil]],
        ]], ['/evil' => '"><img src=x onerror=alert(1)>']);
        $page = $this->pageOf($crawl, '/evil');
        DB::table('page_images')->insert(['page_id' => $page->id, 'src' => 'https://x.test/'.$evil, 'alt' => $evil, 'has_alt' => true, 'width' => 1, 'height' => 1]);

        foreach ([$this->url($project, '', ['crawl' => $crawl->id]), $this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}"), "/projects/{$project->id}/audit/issues/type/TITLE_TOO_LONG?crawl={$crawl->id}"] as $url) {
            $html = $this->actingAs($project->owner)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert', $html, $url);
            $this->assertStringNotContainsString('<img src=x onerror', $html, $url);
        }
        $list = $this->actingAs($project->owner)->get($this->url($project, '', ['crawl' => $crawl->id]))->getContent();
        $this->assertStringNotContainsString(str_repeat('x', 300), $list, 'a very long title is cut for display');
    }

    public function test_the_viewer_cannot_see_the_keyword_form_but_the_editor_can(): void
    {
        [$project, $crawl] = $this->audited();
        $page = $this->pageOf($crawl, '/thin');
        $url = $this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}");

        $this->actingAs($this->userWithRole($project, Role::Viewer))->get($url)->assertOk()->assertDontSee('Save keyword')->assertSee('Only owners, SEO managers and editors can change the keyword.');
        $this->actingAs($this->userWithRole($project, Role::Editor))->get($url)->assertOk()->assertSee('Save keyword');
    }

    public function test_setting_a_keyword_stores_it_rescoring_the_page_and_writes_an_audit_event(): void
    {
        [$project, $crawl] = $this->audited(['/web-design' => ['title' => 'Our services for every kind of company']]);
        $page = $this->pageOf($crawl, '/web-design');
        $before = $page->seo_score;
        $editor = $this->userWithRole($project, Role::Editor);
        $url = $this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}/keyword");

        $this->actingAs($editor)->patch($url, ['keyword' => '  web    design  '])->assertRedirect()->assertSessionHas('success');

        $page->refresh();
        $this->assertSame('web design', $page->target_keyword);
        $this->assertLessThan($before, $page->seo_score, 'the title does not contain the new keyword');
        $this->assertSame('web design', $project->fresh()->settings['page_keywords'][$page->url_hash]);
        $log = AuditLog::where('event', 'page.target_keyword_set')->latest('id')->first();
        $this->assertSame($project->id, $log->project_id);
        $this->assertSame($editor->id, $log->user_id);
        $this->assertSame('web design', $log->new_values['keyword']);
        $this->assertNull($log->old_values['keyword']);

        $this->actingAs($editor)->patch($url, ['keyword' => 'web design'])->assertSessionHas('success', 'Nothing changed.');
        $this->assertSame(1, AuditLog::where('event', 'page.target_keyword_set')->count());

        $this->actingAs($editor)->patch($url, ['keyword' => ''])->assertRedirect();
        $this->assertNull($page->fresh()->target_keyword);
        $this->assertNull($project->fresh()->settings);
        $this->assertSame(2, AuditLog::where('event', 'page.target_keyword_set')->count());
    }

    public function test_keyword_validation(): void
    {
        [$project, $crawl] = $this->audited();
        $page = $this->pageOf($crawl, '/thin');
        $url = $this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}/keyword");
        $owner = $this->actingAs($project->owner);

        $owner->patch($url, ['keyword' => str_repeat('a', 121)])->assertSessionHasErrors('keyword');
        $owner->patch($url, ['keyword' => 'a<b>c'])->assertSessionHasErrors('keyword');
        $owner->patch($url, ['keyword' => "line\x00break"])->assertSessionHasErrors('keyword');
        $owner->patch($url, ['keyword' => ['array']])->assertSessionHasErrors('keyword');
        $owner->patch($url, ['keyword' => str_repeat('ا', 120)])->assertSessionHasNoErrors();
    }

    public function test_viewers_and_outsiders_cannot_set_a_keyword(): void
    {
        [$project, $crawl] = $this->audited();
        $page = $this->pageOf($crawl, '/thin');
        $url = $this->url($project, "/crawls/{$crawl->id}/onpage/{$page->id}/keyword");

        $this->actingAs($this->userWithRole($project, Role::Viewer))->patch($url, ['keyword' => 'x y'])->assertForbidden();
        $this->actingAs(User::factory()->create())->patch($url, ['keyword' => 'x y'])->assertNotFound();
        $this->assertNull($page->fresh()->target_keyword);
        $this->assertSame(0, AuditLog::where('event', 'page.target_keyword_set')->count());
    }

    public function test_a_page_keyword_survives_a_new_crawl_and_drives_the_keyword_issues(): void
    {
        [$project, $first] = $this->audited(['/guide' => ['title' => 'A guide that never names the topic at all', 'h1' => ['A guide'], 'h1_count' => 1]]);
        $page = $this->pageOf($first, '/guide');
        $this->actingAs($project->owner)->patch($this->url($project, "/crawls/{$first->id}/onpage/{$page->id}/keyword"), ['keyword' => 'garden gnomes']);

        $second = $this->completedCrawl($project);
        $this->addPage($second, '/', ['depth' => 0, 'canonical_url' => $project->base_url.'/']);
        $this->addPage($second, '/guide', ['title' => 'A guide that never names the topic at all', 'h1' => ['A guide'], 'h1_count' => 1]);
        app(AuditRunner::class)->run($second);

        $this->assertSame('garden gnomes', $this->pageOf($second, '/guide')->target_keyword);
        $codes = $second->issues()->where('evidence->url', $project->base_url.'/guide')->pluck('rule_code')->all();
        $this->assertContains('TARGET_KEYWORD_MISSING_IN_TITLE', $codes);
        $this->assertContains('TARGET_KEYWORD_MISSING_IN_H1', $codes);
    }

    public function test_project_keywords_are_saved_validated_and_logged_by_owner_and_manager_only(): void
    {
        [$project] = $this->audited();
        $url = "/projects/{$project->id}/audit/keywords";

        $this->actingAs($this->userWithRole($project, Role::Editor))->patch($url, ['keywords' => 'a b'])->assertForbidden();
        $this->actingAs($this->userWithRole($project, Role::Viewer))->patch($url, ['keywords' => 'a b'])->assertForbidden();
        $this->actingAs($project->owner)->patch($url, ['keywords' => "web design\n\n  seo   audit \nweb design"])->assertRedirect(route('audit.settings', $project));

        $this->assertSame(['web design', 'seo audit'], $project->fresh()->settings['target_keywords']);
        $this->assertSame(1, AuditLog::where('event', 'audit.keywords_updated')->count());
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/settings")->assertOk()->assertSee('Target Keywords')->assertSee('seo audit');

        $owner = $this->actingAs($project->owner);
        $owner->patch($url, ['keywords' => implode("\n", array_map(fn ($i) => "kw $i", range(1, 51)))])->assertSessionHasErrors('keywords');
        $owner->patch($url, ['keywords' => str_repeat('a', 121)])->assertSessionHasErrors('keywords');
        $owner->patch($url, ['keywords' => 'bad <script>'])->assertSessionHasErrors('keywords');
        $owner->patch($url, ['keywords' => ''])->assertRedirect();
        $this->assertArrayNotHasKey('target_keywords', (array) $project->fresh()->settings);
    }

    public function test_project_keywords_apply_to_pages_whose_address_contains_them(): void
    {
        $project = $this->createProject(attributes: ['domain' => 'audit-site.test', 'base_url' => 'https://audit-site.test', 'settings' => ['target_keywords' => ['web design']]]);
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/', ['depth' => 0]);
        $this->addPage($crawl, '/services/web-design', ['title' => 'Our services for every kind of company', 'h1' => ['Services'], 'h1_count' => 1]);
        app(AuditRunner::class)->run($crawl);

        $urls = $crawl->issues()->where('rule_code', 'TARGET_KEYWORD_MISSING_IN_TITLE')->get()->pluck('evidence.url')->all();
        $this->assertSame([$project->base_url.'/services/web-design'], $urls);
    }

    public function test_csv_export_has_a_stable_shape_honours_filters_and_neutralises_formulas(): void
    {
        [$project, $crawl] = $this->audited(['/formula' => ['title' => '=HYPERLINK("http://evil")', 'meta_description' => "line one\nline two"]], ['/formula' => '@cmd']);

        $response = $this->actingAs($project->owner)->get($this->url($project, '/export', ['crawl' => $crawl->id]))->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $rows = array_map('str_getcsv', array_filter(explode("\r\n", substr($csv, 3))));
        $this->assertSame('URL', $rows[0][0]);
        $this->assertCount(count(OnPageExportController::COLUMNS), $rows[0]);
        $this->assertCount(4, array_slice($rows, 1), 'home, no-title, thin and formula page');
        foreach ($rows as $row) {
            $this->assertCount(count($rows[0]), $row, 'every row has the same number of cells');
        }
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@cmd", $csv);
        $this->assertStringContainsString('line one line two', $csv);

        $filtered = $this->actingAs($project->owner)->get($this->url($project, '/export', ['crawl' => $crawl->id, 'issue' => 'thin']))->streamedContent();
        $this->assertSame(2, count(array_filter(explode("\r\n", $filtered))), 'header and the thin page only');
    }

    public function test_the_export_contains_only_the_current_projects_rows(): void
    {
        [$project, $crawl] = $this->audited();
        [, $otherCrawl] = $this->audited2();

        $csv = $this->actingAs($project->owner)->get($this->url($project, '/export', ['crawl' => $crawl->id]))->streamedContent();

        $this->assertStringNotContainsString('other-site.test', $csv);
        $this->actingAs($project->owner)->get($this->url($project, '/export', ['crawl' => $otherCrawl->id]))->assertNotFound();
    }

    public function test_an_unaudited_crawl_and_a_crawl_without_page_scores_explain_what_to_do(): void
    {
        $project = $this->createProject();
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/', ['depth' => 0]);

        $this->actingAs($project->owner)->get($this->url($project, '', ['crawl' => $crawl->id]))->assertOk()->assertSee('This crawl has not been audited yet')->assertSee('Open the audit overview');

        $analysed = $this->completedCrawl($project);
        $this->addPage($analysed, '/', ['depth' => 0]);
        app(AuditRunner::class)->run($analysed);
        Crawl::whereKey($analysed->id)->update(['site_facts' => json_encode(['robots' => 'found'])]);
        $this->actingAs($project->owner)->get($this->url($project, '', ['crawl' => $analysed->id]))->assertOk()->assertSee('No page scores for this crawl')->assertSee('Run audit again');

        $this->actingAs(User::factory()->create())->get($this->url($project))->assertNotFound();
    }

    public function test_a_project_without_a_crawl_shows_the_empty_state(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get($this->url($project))->assertOk()->assertSee('No analysis yet')->assertSee('Go to crawls');
    }

    public function test_the_crawl_page_details_link_to_the_on_page_checklist_and_show_the_score(): void
    {
        [$project, $crawl] = $this->audited();
        $page = $this->pageOf($crawl, '/thin');

        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/pages/{$page->id}")->assertOk()
            ->assertSee('SEO Score')->assertSee('Open the SEO checklist')->assertSee("onpage/{$page->id}", false);
    }

    public function test_issue_type_pages_show_the_suggested_fix_template(): void
    {
        [$project, $crawl] = $this->audited();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/type/TITLE_MISSING?crawl={$crawl->id}")->assertOk()
            ->assertSee('Suggested fix')->assertSee('Add a &lt;title&gt; of 30 to 60 characters', false)->assertSee('Missing page title');
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/type/NEAR_DUPLICATE_CONTENT?crawl={$crawl->id}")->assertOk();
    }

    public function test_rerunning_the_audit_recalculates_scores_and_keeps_the_same_issue_count(): void
    {
        [, $crawl] = $this->audited();
        $issues = $crawl->issues()->count();
        $scores = Page::where('crawl_id', $crawl->id)->orderBy('id')->pluck('seo_score')->all();

        app(AuditRunner::class)->run($crawl);

        $this->assertSame($issues, $crawl->issues()->count());
        $this->assertSame($scores, Page::where('crawl_id', $crawl->id)->orderBy('id')->pluck('seo_score')->all());
    }

    public function test_non_html_blocked_and_broken_pages_have_no_page_score(): void
    {
        [$project, $crawl] = $this->audited(['/doc.pdf' => ['content_type' => 'application/pdf'], '/blocked' => ['blocked_by_robots' => true, 'status_code' => null], '/gone' => ['status_code' => 404]]);

        $urls = array_map(fn ($p) => $project->base_url.$p, ['/doc.pdf', '/blocked', '/gone']);
        $this->assertSame(0, Page::where('crawl_id', $crawl->id)->whereIn('url', $urls)->whereNotNull('seo_score')->count());
        $this->assertSame(3, Page::where('crawl_id', $crawl->id)->whereNotNull('seo_score')->count());
    }
}
