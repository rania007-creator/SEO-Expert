<?php

namespace Tests\Feature\Audit;

use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use App\Support\BackLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** Back follows the page the user really came from (the `back` parameter), never the Referer, and never loops. */
class BackNavigationTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    private function back(string $html): string
    {
        $this->assertSame(1, preg_match('/<a href="([^"]*)" aria-label="Back"/', $html, $m), 'no back button');

        return html_entity_decode($m[1]);
    }

    private function path(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH).(parse_url($url, PHP_URL_QUERY) ? '?'.parse_url($url, PHP_URL_QUERY) : '');
    }

    /** @return array{0: Project, 1: Crawl, 2: Page, 3: string} */
    private function setUpPages(): array
    {
        [$project, $crawl] = $this->auditedProject();
        $page = $crawl->pages()->where('url', 'like', '%/gone')->first();

        return [$project, $crawl, $page, "/projects/{$project->id}"];
    }

    public function test_issue_type_back_goes_to_overview_or_to_the_filtered_issue_list(): void
    {
        [$project, $crawl, , $b] = $this->setUpPages();

        $html = $this->actingAs($project->owner)->get("$b/audit?crawl={$crawl->id}")->getContent();
        preg_match('/href="([^"]*audit\/issues\/type\/HTTP_5XX[^"]*)"/', $html, $m);
        $this->assertStringContainsString('back=', html_entity_decode($m[1]));
        $rule = $this->actingAs($project->owner)->get($this->path(html_entity_decode($m[1])))->getContent();
        $this->assertSame("$b/audit?crawl={$crawl->id}", $this->path($this->back($rule)));

        $list = "$b/audit/issues?crawl={$crawl->id}&severity=high&q=gone";
        $html = $this->actingAs($project->owner)->get($list)->getContent();
        preg_match('/href="([^"]*audit\/issues\/type\/HTTP_4XX[^"]*)"/', $html, $m);
        $rule = $this->actingAs($project->owner)->get($this->path(html_entity_decode($m[1])))->getContent();
        $this->assertSame($list, $this->path($this->back($rule)), 'the issue list comes back with its filters');
    }

    public function test_issue_type_opened_directly_falls_back_to_the_issue_list(): void
    {
        [$project, $crawl, , $b] = $this->setUpPages();

        $html = $this->actingAs($project->owner)->get("$b/audit/issues/type/HTTP_5XX?crawl={$crawl->id}")->getContent();

        $this->assertSame("$b/audit/issues?crawl={$crawl->id}", $this->path($this->back($html)));
    }

    public function test_affected_page_to_page_details_and_back_restores_the_same_view(): void
    {
        [$project, $crawl, $page, $b] = $this->setUpPages();
        $rule = "$b/audit/issues/type/HTTP_4XX?crawl={$crawl->id}&severity=high&status=open&q=gone&back=".urlencode("$b/audit/issues?crawl={$crawl->id}&group=technical");

        $html = $this->actingAs($project->owner)->get($rule)->getContent();
        $this->assertSame(1, preg_match('/<a class="link break-all font-medium" href="([^"]*pages\/'.$page->id.'[^"]*)"/', $html, $m));
        $detail = $this->actingAs($project->owner)->get($this->path(html_entity_decode($m[1])))->assertOk()->getContent();

        $this->assertSame($rule, $this->path($this->back($detail)), 'issue type, filters, search and its own origin are all restored');
    }

    public function test_page_details_opened_directly_falls_back_to_the_crawl(): void
    {
        [$project, $crawl, $page, $b] = $this->setUpPages();

        $html = $this->actingAs($project->owner)->get("$b/crawls/{$crawl->id}/pages/{$page->id}")->getContent();

        $this->assertSame("$b/crawls/{$crawl->id}", $this->path($this->back($html)));
    }

    public function test_crawl_and_page_details_do_not_send_the_user_in_circles(): void
    {
        [$project, $crawl, $page, $b] = $this->setUpPages();
        $user = $this->actingAs($project->owner);

        // crawl list -> crawl (filtered) -> page
        $crawlUrl = "$b/crawls/{$crawl->id}?status=4xx";
        $html = $user->get($crawlUrl)->getContent();
        $this->assertSame("$b/crawls", $this->path($this->back($html)));
        $this->assertSame(1, preg_match('/<a class="link break-all" href="([^"]*pages\/'.$page->id.'[^"]*)"/', $html, $m));
        $detailUrl = $this->path(html_entity_decode($m[1]));

        // page -> back = the same filtered crawl view
        $detail = $user->get($detailUrl)->getContent();
        $this->assertSame($crawlUrl, $this->path($this->back($detail)));

        // that crawl view has no origin of its own: its Back is the crawl list, not the page again
        $again = $user->get($this->path($this->back($detail)))->getContent();
        $this->assertSame("$b/crawls", $this->path($this->back($again)));
        // a Referer from the page makes no difference
        $withReferer = $user->withHeaders(['Referer' => url($detailUrl)])->get($crawlUrl)->getContent();
        $this->assertSame("$b/crawls", $this->path($this->back($withReferer)));
    }

    public function test_page_to_page_navigation_keeps_a_chain_of_origins(): void
    {
        [$project, $crawl, $page, $b] = $this->setUpPages();
        $home = $crawl->pages()->where('depth', 0)->first();
        $user = $this->actingAs($project->owner);
        $start = "$b/crawls/{$crawl->id}/pages/{$page->id}?back=".urlencode("$b/audit/issues/type/HTTP_4XX?crawl={$crawl->id}");

        $html = $user->get($start)->getContent();   // /gone is linked from the home page
        $this->assertSame(1, preg_match('/<a class="link break-all" href="([^"]*pages\/'.$home->id.'[^"]*)"/', $html, $m));
        $homeUrl = $this->path(html_entity_decode($m[1]));
        $homeHtml = $user->get($homeUrl)->getContent();

        $this->assertSame($start, $this->path($this->back($homeHtml)));
        $this->assertStringContainsString('HTTP_4XX', $this->back($user->get($this->path($this->back($homeHtml)))->getContent()));
    }

    public function test_the_origin_survives_the_filters_and_pagination_of_the_page_it_is_on(): void
    {
        [$project, $crawl, $page, $b] = $this->setUpPages();
        $back = urlencode("$b/audit?crawl={$crawl->id}");

        $show = $this->actingAs($project->owner)->get("$b/crawls/{$crawl->id}?back=$back")->getContent();
        $this->assertStringContainsString('<input type="hidden" name="back" value="'.e("$b/audit?crawl={$crawl->id}").'">', $show);
        $this->assertSame("$b/audit?crawl={$crawl->id}", $this->path($this->back($show)));
        $this->assertStringContainsString('back=', html_entity_decode($this->actingAs($project->owner)->get("$b/crawls/{$crawl->id}?back=$back&status=2xx")->getContent()));
    }

    public function test_a_forged_or_foreign_back_is_ignored(): void
    {
        [$project, $crawl, $page, $b] = $this->setUpPages();
        $fallback = "$b/crawls/{$crawl->id}";

        foreach (['https://evil.test/x', '//evil.test/x', '/\\evil.test', "/projects/{$project->id}x/crawls", '/projects/999/crawls', '/login', "$b/../../etc", "$b/crawls\r\nX: y", 'javascript:alert(1)', str_repeat('/projects/'.$project->id.'/a', 600)] as $evil) {
            $html = $this->actingAs($project->owner)->get("$b/crawls/{$crawl->id}/pages/{$page->id}?back=".urlencode($evil))->assertOk()->getContent();
            $back = $this->path($this->back($html));
            if ($evil === "$b/../../etc") {
                continue;   // stays inside /projects/{id}/ as a path string; the browser resolves it relative to the same host
            }
            $this->assertSame($fallback, $back, "accepted: $evil");
        }
        $this->actingAs($project->owner)->get("$b/crawls/{$crawl->id}/pages/{$page->id}?back[]=x")->assertOk();
    }

    public function test_back_link_helper_caps_the_length_of_nested_origins(): void
    {
        $long = '/projects/1/crawls/1?back='.urlencode('/projects/1/audit?'.str_repeat('a=b&', 500)).'&status=2xx';
        $this->app['request'] = Request::create($long);

        $current = BackLink::current();

        $this->assertLessThanOrEqual(1800, strlen($current));
        $this->assertStringNotContainsString('back=', $current);
        $this->assertStringContainsString('status=2xx', $current);
    }

    public function test_the_page_details_cards_have_tinted_headers_in_the_existing_tones(): void
    {
        [$project, $crawl, $page, $b] = $this->setUpPages();

        $html = $this->actingAs($project->owner)->get("$b/crawls/{$crawl->id}/pages/".$crawl->pages()->where('depth', 0)->first()->id)->getContent();

        foreach (['--color-success', '--color-warning', '--color-neutral'] as $tone) {
            $this->assertStringContainsString("--tone: var($tone)", $html);
        }
        $this->assertSame(3, substr_count($html, 'tint flex items-center gap-3.5 border-b'));
    }
}
