<?php

namespace Tests\Feature\Crawler;

use App\Enums\CrawlStatus;
use App\Enums\CrawlTrigger;
use App\Enums\Role;
use App\Http\Controllers\Crawls\CrawlExportController;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CrawlsFixtureSite;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Crawl & Audit interface: verification state per role, PDF/CSV export, filters, kebab menus, back link. */
class CrawlUiTest extends TestCase
{
    use CrawlsFixtureSite, CreatesProjects, RefreshDatabase;

    private function unverifiedWith(Role $role): array
    {
        $project = $this->createProject(verified: false);

        return [$project, $this->userWithRole($project, $role)];
    }

    public function test_owner_of_an_unverified_project_sees_the_verify_state_and_nothing_else(): void
    {
        [$project, $owner] = $this->unverifiedWith(Role::Owner);
        Crawl::factory()->forProject($project)->completedCrawl()->create();

        $html = $this->actingAs($owner)->get("/projects/{$project->id}/crawls")->assertOk()
            ->assertSee('Verify Your Website')
            ->assertSee('Your website needs to be verified before you can start crawling and auditing.')
            ->assertSee('Verify Website')
            ->assertSee(route('projects.edit', $project).'#verification', false)
            ->getContent();

        foreach (['Crawl History', 'Crawl Entries', 'Audit Results', 'Start a Crawl', 'No crawls yet', 'Apply Filters'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
    }

    public function test_other_roles_see_the_contact_the_owner_message_and_no_verify_button(): void
    {
        foreach ([Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            [$project, $user] = $this->unverifiedWith($role);

            $html = $this->actingAs($user)->get("/projects/{$project->id}/crawls")->assertOk()
                ->assertSee('Website Verification Required')
                ->assertSee('Please contact the project owner to complete website verification before crawling and auditing can begin.')
                ->assertDontSee('Verify Website')
                ->assertDontSee('Verify Your Website')
                ->getContent();

            $this->assertStringNotContainsString('#verification', $html, "{$role->value} must not get a verify link");
            $this->assertStringNotContainsString('Crawl History', $html);
        }
    }

    public function test_verification_cannot_be_bypassed_by_calling_the_urls_directly(): void
    {
        [$project, $owner] = $this->unverifiedWith(Role::Owner);
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create();
        $page = Page::factory()->forCrawl($crawl)->create();

        foreach (['', '/progress', '/export', '/export/pdf', "/pages/{$page->id}"] as $suffix) {
            $this->actingAs($owner)->get("/projects/{$project->id}/crawls/{$crawl->id}$suffix")->assertForbidden();
        }
        $this->actingAs($owner)->post("/projects/{$project->id}/crawls", ['max_pages' => 5, 'max_depth' => 1])->assertForbidden();
    }

    public function test_verified_projects_show_the_full_interface_to_every_role(): void
    {
        foreach ([Role::Owner, Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            $project = $this->fixtureProject("site-{$role->value}.com");
            $user = $this->userWithRole($project, $role);
            $this->crawl($project, ['max_pages' => 3]);

            $html = $this->actingAs($user)->get("/projects/{$project->id}/crawls")->assertOk()
                ->assertSee('Crawl History')->assertSee('View previous crawling activities and their results.')
                ->assertDontSee('Verify Your Website')->assertDontSee('Website Verification Required')
                ->getContent();

            $canStart = in_array($role, [Role::Owner, Role::SeoManager], true);
            $this->assertSame($canStart, str_contains($html, 'Start a Crawl'), "start form for {$role->value}");
        }
    }

    public function test_crawl_page_has_one_container_with_filters_headings_kebab_and_back_arrow(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project, ['max_pages' => 5]);

        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}")->assertOk()
            ->assertSee('Crawl Entries')->assertSee('Review the pages discovered during the selected crawl.')
            ->assertSee('Reset Filters')->assertSee('Apply Filters')
            ->assertSee('Inbound Links')->assertSee('Response Time')
            ->assertSee('Export CSV')->assertSee('Export PDF')
            ->assertSee('aria-label="Back"', false)
            ->assertDontSee('All crawls')
            ->getContent();

        foreach (['Search', 'Status', 'Indexable', 'Depth', 'Sitemap', 'Orphan'] as $label) {
            $this->assertMatchesRegularExpression('/<label for="[a-z]+" class="[^"]*">\s*'.$label.'\s*<\/label>/', $html, "visible label for $label");
        }
        $this->assertStringNotContainsString('class="sr-only">Status', $html);
        $this->assertStringContainsString('aria-haspopup="menu"', $html);
        $this->assertStringContainsString('View Details', $html);
        // filters and table share a single card
        $this->assertSame(1, substr_count($html, 'role="search"'));
    }

    public function test_reset_filters_link_points_to_the_unfiltered_crawl_and_filters_still_work(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project);
        $base = "/projects/{$project->id}/crawls/{$crawl->id}";

        $this->actingAs($project->owner)->get("$base?status=4xx&q=gone&depth=1&sort=url")->assertOk()
            ->assertSee('href="'.url($base).'" class="inline-flex', false)
            ->assertSee('gone.html');
    }

    public function test_pdf_export_returns_a_pdf_with_the_crawl_data(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project, ['max_pages' => 4]);

        $response = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/export/pdf")->assertOk();

        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_pdf_template_lists_pages_escapes_text_and_notes_truncation(): void
    {
        $project = $this->fixtureProject();
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create(['pages_crawled' => 1]);
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/x')->create(['title' => '<script>alert(1)</script>', 'status_code' => 200]);

        $html = view('crawls.pdf', ['project' => $project, 'crawl' => $crawl->load('starter'), 'pages' => $crawl->pages, 'total' => 1500, 'max' => 1000, 'generatedAt' => now()])->render();

        $this->assertStringContainsString($project->base_url.'/x', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('Showing the first 1000 of 1500 pages', $html);
    }

    public function test_pdf_export_of_a_foreign_crawl_is_not_found(): void
    {
        $mine = $this->fixtureProject();
        $other = $this->createProject(attributes: ['domain' => 'foreign-one.com', 'base_url' => 'https://foreign-one.com']);
        $foreign = Crawl::factory()->forProject($other)->completedCrawl()->create();

        $this->actingAs($mine->owner)->get("/projects/{$mine->id}/crawls/{$foreign->id}/export/pdf")->assertNotFound();
    }

    public function test_history_rows_have_a_kebab_menu_with_cancel_only_for_active_crawls_and_managers(): void
    {
        $project = $this->fixtureProject();
        Crawl::factory()->forProject($project)->running()->create();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $owner = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->assertOk()->getContent();
        $this->assertStringContainsString('View Crawl', $owner);
        $this->assertStringContainsString('Cancel Crawl', $owner);

        $v = $this->actingAs($viewer)->get("/projects/{$project->id}/crawls")->assertOk()->getContent();
        $this->assertStringContainsString('View Crawl', $v);
        $this->assertStringContainsString('Export PDF', $v);
        $this->assertStringNotContainsString('Cancel Crawl', $v);
    }

    // ---- sidebar ---------------------------------------------------------------------------------------------

    public function test_the_sidebar_always_lists_crawl_and_audit_for_every_role_on_every_page(): void
    {
        $project = $this->fixtureProject();
        foreach ([Role::Owner, Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            $user = $this->userWithRole($project, $role);
            foreach (['/dashboard', '/projects', "/projects/{$project->id}", "/projects/{$project->id}/crawls"] as $url) {
                $this->actingAs($user)->get($url)->assertOk()->assertSee(route('crawls.overview'), false);
            }
        }
    }

    public function test_the_sidebar_entry_opens_the_crawls_of_the_current_or_only_project(): void
    {
        $project = $this->fixtureProject();
        $owner = $project->owner;

        $this->actingAs($owner)->get(route('crawls.overview'))->assertRedirect(route('crawls.index', $project));

        $second = $this->createProject($owner, attributes: ['domain' => 'second-site.com', 'base_url' => 'https://second-site.com']);
        $this->actingAs($owner)->get(route('crawls.overview'))->assertOk()->assertSee('second-site.com')->assertSee(route('crawls.index', $second), false);

        $this->actingAs($owner)->get("/projects/{$second->id}")->assertOk();
        $this->actingAs($owner)->get(route('crawls.overview'))->assertRedirect(route('crawls.index', $second));
    }

    public function test_the_sidebar_entry_for_a_user_without_projects_shows_an_empty_state_not_a_broken_link(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('crawls.overview'))->assertOk()->assertSee('You are not a member of any project yet');
        auth()->logout();
        $this->flushSession();
        $this->get(route('crawls.overview'))->assertRedirect('/login');
    }

    public function test_the_overview_never_lists_projects_of_other_users(): void
    {
        $mine = $this->fixtureProject();
        $this->createProject(attributes: ['domain' => 'secret-other.com', 'base_url' => 'https://secret-other.com']);
        $this->createProject($mine->owner, attributes: ['domain' => 'mine-two.com', 'base_url' => 'https://mine-two.com']);

        $this->actingAs($mine->owner)->get(route('crawls.overview'))->assertOk()->assertDontSee('secret-other.com');
    }

    // ---- crawl history filters -------------------------------------------------------------------------------

    public function test_crawl_history_filters_by_status_trigger_and_date_and_reset_restores_everything(): void
    {
        $project = $this->fixtureProject();
        $user = $project->owner;
        $done = Crawl::factory()->forProject($project)->completedCrawl()->create(['created_at' => '2026-01-10 10:00:00']);
        $failed = Crawl::factory()->forProject($project)->create(['status' => CrawlStatus::Failed, 'created_at' => '2026-02-10 10:00:00']);
        $scheduled = Crawl::factory()->forProject($project)->completedCrawl()->create(['trigger' => CrawlTrigger::Scheduled, 'created_at' => '2026-03-10 10:00:00']);
        $show = fn ($c) => route('crawls.show', [$project, $c]);
        $get = fn (string $q) => $this->actingAs($user)->get("/projects/{$project->id}/crawls$q")->assertOk();

        $get('?status=failed')->assertSee($show($failed), false)->assertDontSee($show($done), false);
        $get('?trigger=scheduled')->assertSee($show($scheduled), false)->assertDontSee($show($failed), false);
        $get('?from=2026-02-01&to=2026-02-28')->assertSee($show($failed), false)->assertDontSee($show($done), false)->assertDontSee($show($scheduled), false);
        $get('?status=nonsense&from=not-a-date')->assertSee($show($done), false);
        $get('?status=failed&trigger=scheduled')->assertSee('No crawls match these filters.');

        $reset = $get('?status=failed')->getContent();
        $this->assertStringContainsString('Reset Filters', $reset);
        $get('')->assertSee($show($done), false)->assertSee($show($failed), false)->assertSee($show($scheduled), false);
    }

    public function test_crawl_history_has_labelled_filters_in_one_container_with_the_table(): void
    {
        $project = $this->fixtureProject();
        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->assertOk()->getContent();

        foreach (['Status', 'Started By', 'From Date', 'To Date'] as $label) {
            $this->assertMatchesRegularExpression('/<label for="[a-z]+" class="[^"]*">\s*'.$label.'\s*<\/label>/', $html, "label $label");
        }
        $this->assertSame(1, substr_count($html, 'role="search"'));
        $this->assertLessThan(strpos($html, 'Crawl History'), strpos($html, 'Apply Filters'), 'filters come before the table heading');
    }

    // ---- project overview: info cards and next steps ---------------------------------------------------------

    public function test_the_full_website_url_is_shown_and_wraps_instead_of_being_truncated(): void
    {
        $domain = 'a-really-long-subdomain-name.another-long-section.example-company-website.com';
        $project = $this->createProject(attributes: ['domain' => $domain, 'base_url' => 'https://'.$domain]);

        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}")->assertOk()->assertSee($domain)->getContent();

        $this->assertStringContainsString('<span class="break-all">'.$domain.'</span>', $html);
        $this->assertStringNotContainsString('truncate">'.$domain, $html);
    }

    public function test_info_cards_use_status_tones_for_verification(): void
    {
        $verified = $this->createProject();
        $pending = $this->createProject(verified: false);

        $this->actingAs($verified->owner)->get("/projects/{$verified->id}")->assertOk()->assertSee('--tone: var(--color-success)', false)->assertSee('Verified');
        $this->actingAs($pending->owner)->get("/projects/{$pending->id}")->assertOk()->assertSee('--tone: var(--color-warning)', false)->assertSee('Pending');
    }

    public function test_next_steps_are_done_active_or_pending_and_completed_steps_are_not_clickable(): void
    {
        $step = fn ($html, $key) => preg_match('/<li[^>]*data-step="'.$key.'" data-state="([a-z]+)"[^>]*>(.*?)<\/li>/s', $html, $m) ? [$m[1], $m[2]] : [null, ''];

        // unverified: step 1 active (owner gets a link), step 2 pending and not a link
        $project = $this->createProject(verified: false);
        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}")->getContent();
        [$state1, $body1] = $step($html, 'verify');
        [$state2, $body2] = $step($html, 'crawl');
        $this->assertSame('active', $state1);
        $this->assertStringContainsString('#verification', $body1);
        $this->assertSame('pending', $state2);
        $this->assertStringNotContainsString('<a ', $body2);

        // non-owners get no verify link
        $manager = $this->userWithRole($project, Role::SeoManager);
        [, $managerBody] = $step($this->actingAs($manager)->get("/projects/{$project->id}")->getContent(), 'verify');
        $this->assertStringNotContainsString('<a ', $managerBody);

        // verified, no crawl yet: step 1 done (no link), step 2 active (link)
        $verified = $this->createProject();
        $html = $this->actingAs($verified->owner)->get("/projects/{$verified->id}")->getContent();
        [$state1, $body1] = $step($html, 'verify');
        [$state2, $body2] = $step($html, 'crawl');
        $this->assertSame('done', $state1);
        $this->assertStringNotContainsString('<a ', $body1);
        $this->assertSame('active', $state2);
        $this->assertStringContainsString(route('crawls.index', $verified), $body2);

        // after a completed crawl both are done and neither is clickable
        Crawl::factory()->forProject($verified)->completedCrawl()->create();
        $html = $this->actingAs($verified->owner)->get("/projects/{$verified->id}")->getContent();
        [$state2, $body2] = $step($html, 'crawl');
        $this->assertSame('done', $state2);
        $this->assertStringNotContainsString('<a ', $body2);
        $this->assertStringContainsString('aria-disabled="true"', $html);
    }

    // ---- information blocks ------------------------------------------------------------------------------------

    public function test_information_blocks_use_tinted_panels(): void
    {
        $project = $this->fixtureProject();
        $failed = Crawl::factory()->forProject($project)->create(['status' => CrawlStatus::Failed, 'error_message' => 'It broke']);
        $cancelled = Crawl::factory()->forProject($project)->create(['status' => CrawlStatus::Cancelled]);

        $this->actingAs($project->owner)->get(route('crawls.show', [$project, $failed]))->assertOk()
            ->assertSee('--tone: var(--color-danger)', false)->assertSee('This crawl failed')->assertSee('It broke');
        $this->actingAs($project->owner)->get(route('crawls.show', [$project, $cancelled]))->assertOk()
            ->assertSee('--tone: var(--color-warning)', false)->assertSee('This crawl was cancelled');
        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->assertOk()
            ->assertSee('--tone: var(--color-info)', false)->assertSee('Start a Crawl');
    }

    // ---- export structure -----------------------------------------------------------------------------------

    private function parseCsv(string $csv): array
    {
        $csv = ltrim($csv, "\xEF\xBB\xBF");
        $rows = [];
        $handle = fopen('php://memory', 'w+');
        fwrite($handle, $csv);
        rewind($handle);
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function test_csv_columns_line_up_with_their_headings_on_every_row(): void
    {
        $project = $this->fixtureProject();
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create();
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/a')->create([
            'title' => "Multi\nline, \"quoted\" \\ title", 'status_code' => 200, 'depth' => 2, 'word_count' => 321, 'inbound_links' => 4,
            'response_time_ms' => 150, 'is_indexable' => true, 'in_sitemap' => false, 'is_orphan' => true, 'meta_description' => null,
        ]);
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/b')->create(['status_code' => null, 'fetch_error' => 'timeout', 'title' => null, 'depth' => 1]);

        $csv = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/export")->assertOk()->streamedContent();
        $rows = $this->parseCsv($csv);

        $this->assertCount(3, $rows);
        $headings = $rows[0];
        $this->assertSame(count(CrawlExportController::COLUMNS), count($headings));
        foreach ($rows as $i => $row) {
            $this->assertCount(count($headings), $row, "row $i has the same number of cells as the heading");
        }
        $by = fn (array $row) => array_combine($headings, $row);
        $b = $by($rows[1]);   // depth 1 comes first (default sort: depth ascending)
        $a = $by($rows[2]);
        $this->assertSame($project->base_url.'/a', $a['URL']);
        $this->assertSame('200', $a['Status Code']);
        $this->assertSame('2', $a['Depth']);
        $this->assertSame('Multi line, "quoted" \\ title', $a['Title']);
        $this->assertSame('', $a['Meta Description']);
        $this->assertSame('321', $a['Words']);
        $this->assertSame('4', $a['Inbound Links']);
        $this->assertSame('150', $a['Response Time (ms)']);
        $this->assertSame('Yes', $a['Indexable']);
        $this->assertSame('No', $a['In Sitemap']);
        $this->assertSame('Yes', $a['Orphan Page']);
        $this->assertSame('', $b['Status Code']);
        $this->assertSame('timeout', $b['Fetch Error']);
        $this->assertSame('', $b['Title']);
    }

    public function test_exports_use_the_filters_and_sort_of_the_page(): void
    {
        $project = $this->fixtureProject();
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create();
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/ok-page')->create(['status_code' => 200, 'depth' => 3]);
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/gone-page')->create(['status_code' => 404, 'depth' => 1]);
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/other-gone')->create(['status_code' => 404, 'depth' => 2]);

        $csv = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/export?status=4xx&sort=depth&dir=desc")->streamedContent();
        $rows = $this->parseCsv($csv);

        $this->assertCount(3, $rows);
        $this->assertSame($project->base_url.'/other-gone', $rows[1][0], 'depth descending');
        $this->assertSame($project->base_url.'/gone-page', $rows[2][0]);
        $this->assertStringNotContainsString('ok-page', $csv);

        $all = $this->parseCsv($this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/export")->streamedContent());
        $this->assertCount(4, $all);

        $html = view('crawls.pdf', ['project' => $project, 'crawl' => $crawl->load('starter'), 'pages' => $crawl->pages()->where('status_code', 404)->get(), 'total' => 2, 'max' => 1000, 'generatedAt' => now(), 'activeFilters' => ['status' => '4xx']])->render();
        $this->assertStringContainsString('Filters applied', $html);
        $this->assertStringContainsString('status = 4xx', $html);
        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/export/pdf?status=4xx")->assertOk();
    }

    public function test_pdf_has_aligned_headings_a_repeating_header_and_page_numbers(): void
    {
        $project = $this->fixtureProject();
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create();
        Page::factory()->forCrawl($crawl)->withUrl($project->base_url.'/p')->create(['status_code' => 200]);

        $html = view('crawls.pdf', ['project' => $project, 'crawl' => $crawl->load('starter'), 'pages' => $crawl->pages, 'total' => 1, 'max' => 1000, 'generatedAt' => now(), 'activeFilters' => []])->render();

        $this->assertSame(8, preg_match_all('/<th[ >]/', $html), 'eight headings');
        $this->assertSame(8, substr_count($html, '<col '), 'eight column widths');
        $this->assertSame(8, preg_match_all('/<td[ >]/', explode('<tbody>', $html)[1]), 'eight cells in the row');
        $this->assertStringContainsString('table-header-group', $html);
        $this->assertStringContainsString('counter(page)', $html);
    }

    // ---- dates ------------------------------------------------------------------------------------------------

    public function test_backend_rejects_future_dates_and_reversed_ranges_and_shows_the_message_under_the_field(): void
    {
        $project = $this->fixtureProject();
        $old = Crawl::factory()->forProject($project)->completedCrawl()->create(['created_at' => '2026-01-10 10:00:00']);
        $get = fn (string $q) => $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls$q")->assertOk();
        $tomorrow = now()->addDay()->format('Y-m-d');

        $get('?from=2026-03-01&to=2026-02-01')->assertSee('To date cannot be earlier than From date.')->assertSee(route('crawls.show', [$project, $old]), false);
        $get("?from=$tomorrow")->assertSee('From date cannot be in the future.');
        $get("?to=$tomorrow")->assertSee('To date cannot be in the future.');
        $get('?from=garbage')->assertSee('From date is not a valid date.');
        $valid = $get('?from=2026-01-01&to=2026-01-31')->assertSee(route('crawls.show', [$project, $old]), false)->getContent();
        $this->assertMatchesRegularExpression('/id="to-error"[^>]*>\s*<\/p>/', $valid, 'no server message for a valid range');
        $get('?from=2026-01-11')->assertDontSee(route('crawls.show', [$project, $old]), false);
    }

    public function test_date_fields_carry_max_today_and_a_dynamic_min_and_a_red_message_area(): void
    {
        $project = $this->fixtureProject();
        $today = now()->format('Y-m-d');

        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'max="'.$today.'"'));
        $this->assertStringContainsString('x-bind:min="from || null"', $html);
        $this->assertStringContainsString('To date cannot be earlier than From date.', $html);
        $this->assertStringContainsString('text-danger', $html);
        $this->assertStringContainsString('$event.preventDefault()', $html);
    }

    // ---- project dropdown, back links, labels, layout -----------------------------------------------------------

    public function test_project_dropdown_stays_inside_crawl_and_audit(): void
    {
        $project = $this->fixtureProject();
        $second = $this->createProject($project->owner, attributes: ['domain' => 'second-one.com', 'base_url' => 'https://second-one.com']);

        $inCrawls = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->assertOk()->getContent();
        $this->assertStringContainsString('<option value="'.route('crawls.index', $second).'"', $inCrawls);
        $this->assertStringContainsString('<option value="'.route('crawls.overview', ['all' => 1]).'"', $inCrawls);
        $this->assertStringNotContainsString('<option value="'.route('projects.show', $second).'"', $inCrawls);

        $elsewhere = $this->actingAs($project->owner)->get("/projects/{$project->id}")->assertOk()->getContent();
        $this->assertStringContainsString('<option value="'.route('projects.show', $second).'"', $elsewhere);

        // choosing a project makes it the active one; "All projects" shows the picker and forgets the selection
        $this->actingAs($project->owner)->get(route('crawls.index', $second))->assertOk();
        $this->get(route('crawls.overview'))->assertRedirect(route('crawls.index', $second));
        $this->get(route('crawls.overview', ['all' => 1]))->assertOk()->assertSee('Choose a project');
        $this->get(route('crawls.overview'))->assertOk()->assertSee('Choose a project');
    }

    public function test_project_dropdown_cannot_reach_a_project_the_user_is_not_a_member_of(): void
    {
        $project = $this->fixtureProject();
        $foreign = $this->createProject(attributes: ['domain' => 'foreign-two.com', 'base_url' => 'https://foreign-two.com']);

        $html = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->getContent();

        $this->assertStringNotContainsString(route('crawls.index', $foreign), $html);
        $this->actingAs($project->owner)->get(route('crawls.index', $foreign))->assertNotFound();
    }

    public function test_back_buttons_are_icon_only_on_the_left_of_nested_pages_and_not_on_the_history(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project, ['max_pages' => 3]);
        $page = $crawl->pages()->first();

        $history = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->getContent();
        $this->assertStringNotContainsString('aria-label="Back"', $history);

        $show = $this->actingAs($project->owner)->get(route('crawls.show', [$project, $crawl]))->assertOk()
            ->assertSee('href="'.route('crawls.index', $project).'" aria-label="Back"', false)->assertDontSee('All crawls')->getContent();
        $this->assertStringContainsString('role="tooltip"', $show);

        $this->actingAs($project->owner)->get(route('crawls.pages.show', [$project, $crawl, $page]))->assertOk()
            ->assertSee('href="'.route('crawls.show', [$project, $crawl]).'" aria-label="Back"', false)->assertDontSee('Back to crawl');
    }

    public function test_back_from_page_details_returns_to_the_filtered_entries(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project, ['max_pages' => 3]);
        $page = $crawl->pages()->first();
        $filtered = route('crawls.show', [$project, $crawl]).'?status=2xx&page=1';

        // The links of the entries table carry the address of the filtered view as `back`; Page Details returns exactly there.
        $html = $this->actingAs($project->owner)->get($filtered)->getContent();
        $this->assertStringContainsString('back='.rawurlencode(parse_url($filtered, PHP_URL_PATH).'?status=2xx&page=1'), $html);
        $this->actingAs($project->owner)->get(route('crawls.pages.show', [$project, $crawl, $page, 'back' => parse_url($filtered, PHP_URL_PATH).'?status=2xx&page=1']))
            ->assertSee('href="'.e(parse_url($filtered, PHP_URL_PATH).'?status=2xx&page=1').'" aria-label="Back"', false);
        // the Referer is no longer used, and an outside address is never accepted as a back target
        $this->actingAs($project->owner)->withHeader('Referer', $filtered)->get(route('crawls.pages.show', [$project, $crawl, $page]))
            ->assertSee('href="'.route('crawls.show', [$project, $crawl]).'" aria-label="Back"', false);
        $this->actingAs($project->owner)->get(route('crawls.pages.show', [$project, $crawl, $page, 'back' => 'https://evil.example/']))->assertDontSee('evil.example');
    }

    public function test_filter_dropdowns_use_context_specific_default_labels(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project, ['max_pages' => 3]);

        $entries = $this->actingAs($project->owner)->get(route('crawls.show', [$project, $crawl]))->getContent();
        foreach (['All Statuses', 'All Pages', 'All Depths'] as $label) {
            $this->assertStringContainsString($label, $entries);
        }
        $this->assertStringNotContainsString('>Any', $entries);
        $this->assertStringNotContainsString('Any status', $entries);

        $history = $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->getContent();
        $this->assertStringContainsString('All Statuses', $history);
        $this->assertStringContainsString('Everyone', $history);
        $this->assertStringNotContainsString('>Any', $history);
        $this->assertStringNotContainsString('Anyone', $history);
    }

    public function test_crawl_entries_filters_are_in_two_rows_and_the_table_scrolls_sideways(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project, ['max_pages' => 3]);

        $html = $this->actingAs($project->owner)->get(route('crawls.show', [$project, $crawl]))->getContent();

        $this->assertStringContainsString('lg:grid-cols-4', $html, 'four equal columns: Search, Status, Indexable, Depth, then Sitemap, Orphan and the actions');
        $this->assertMatchesRegularExpression('/>\s*Actions\s*<\/th>/', $html, 'visible Actions heading');
        $this->assertStringContainsString('sticky right-0', $html, 'the Actions column stays visible while scrolling');
        $this->assertStringContainsString('table-scroll', $html);
        $this->assertStringContainsString('min-w-[86rem]', $html);
        $this->assertStringContainsString('data-keep-scroll', $html);
        $this->assertStringContainsString('crawls-scroll', $html);
        $this->assertStringNotContainsString('line-clamp', $html, 'long URLs and titles are wrapped, not cut');
    }

    public function test_page_details_keeps_all_information_in_sections(): void
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project);
        $page = $crawl->pages()->where('url', 'like', '%redirect-start')->first() ?? $crawl->pages()->first();

        $html = $this->actingAs($project->owner)->get(route('crawls.pages.show', [$project, $crawl, $page]))->assertOk()->getContent();

        foreach (['Page Details', 'Indexing', 'Content', 'Technical', 'Redirect path', 'Pages linking here', 'Links on this page', 'Images',
            'Indexable', 'Meta robots', 'X-Robots-Tag', 'Canonical', 'In sitemap', 'Orphan page', 'Content type', 'Language', 'Words', 'Size',
            'Structured data', 'Depth', 'Response time', 'Viewport tag', 'Open Graph tags', 'Scripts / stylesheets / images',
            'Insecure (mixed content) resources', 'Meta refresh target', 'Meta description', 'Title'] as $text) {
            $this->assertStringContainsString($text, $html, "Page Details shows $text");
        }
        $this->assertStringContainsString('accent-card', $html);
    }
}
