<?php

declare(strict_types=1);

namespace Tests\Feature\Execution;

use App\Enums\ActionStatus as S;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Models\WebsiteChangeLog;
use App\Services\Actions\ActionStaleness;
use App\Services\Actions\ActionWorkflow;
use App\Services\Crawler\FakeHttpFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\ConnectsWebsite;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FakeCustomApiSite;
use Tests\TestCase;

/**
 * Regression: the website applied the approved change but its answer was lost (timeout). Module 9's stale check must recognise a page that
 * already shows the approved value as "not stale", so a retry completes without writing a second time; every other stale answer is unchanged.
 */
class RetryAfterLostAnswerTest extends TestCase
{
    use BuildsActions, ConnectsWebsite, CreatesProjects, RefreshDatabase;

    private function page(string $title): string
    {
        return '<html><head><title>'.$title.'</title></head><body><h1>Hi</h1></body></html>';
    }

    private function approved(): Action
    {
        return $this->makeAction($this->createProject(), S::Approved, ['current_known' => true, 'current_value' => 'Old title', 'proposed_value' => 'New title for A']);
    }

    public function test_a_page_that_already_shows_the_approved_value_is_not_stale(): void
    {
        $a = $this->approved();
        $s = app(ActionStaleness::class);

        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->page('New title for A'));
        $this->assertFalse($s->isStale($a));
        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->page("New   title\nfor A"));   // whitespace only, as for the old value
        $this->assertFalse($s->isStale($a));
    }

    public function test_every_other_stale_answer_is_unchanged(): void
    {
        $a = $this->approved();
        $s = app(ActionStaleness::class);

        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->page('Old title'));
        $this->assertFalse($s->isStale($a));                       // unchanged page
        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->page('Somebody else edited it'));
        $this->assertTrue($s->isStale($a));                        // a third value is still a change
        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->page('new title for a'));
        $this->assertTrue($s->isStale($a));                        // only an exact match (apart from whitespace) counts as applied
        app(FakeHttpFetcher::class)->addError($a->target_ref);
        $this->assertNull($s->isStale($a));                        // unreachable: still unknown

        $unknown = $this->makeAction($a->project, S::Approved, ['current_known' => false, 'current_value' => null]);
        $this->assertNull($s->isStale($unknown));                  // unknown original: still unknown
    }

    public function test_custom_api_retry_after_a_lost_answer_completes_without_a_second_write(): void
    {
        $project = $this->createProject();
        $url = 'https://'.$project->domain.'/products/a';
        $site = $this->connectCustomApi($project, (new FakeCustomApiSite($project->domain, app(FakeHttpFetcher::class)))->add($url));
        $a = $this->makeAction($project, S::Approved);

        // The website stores the change, but the connection drops before its answer arrives.
        $site->resources[$url]['title'] = 'New title for A';
        $site->add($url, $site->resources[$url]);
        $first = WebsiteChangeLog::query()->create([
            'project_id' => $project->id, 'action_id' => $a->id, 'kind' => 'execute', 'provider' => 'custom_api', 'status' => 'unknown', 'field' => 'title',
            'previous_value' => 'Old title', 'applied_value' => 'New title for A', 'idempotency_key' => hash('sha256', 'lost-answer'),
        ]);
        app(ActionWorkflow::class)->transition($a, S::Executing, null, 'Execution started');
        app(ActionWorkflow::class)->transition($a, S::Failed, null, 'The write was sent but the website did not confirm it.');

        // The manager retries.
        app(ActionWorkflow::class)->transition($a->fresh(), S::Approved, $project->owner, 'Retry');
        ExecuteActionJob::dispatchSync($a->id);
        $a->refresh();

        $this->assertSame(S::Completed, $a->status, (string) $a->last_error);
        $this->assertSame('verified', $a->verification_status);
        $this->assertSame([], $site->writes);
        $this->assertSame('already', WebsiteChangeLog::query()->where('action_id', $a->id)->where('id', '>', $first->id)->value('status'));
    }
}
