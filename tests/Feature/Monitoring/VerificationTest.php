<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Contracts\HttpFetcher;
use App\Enums\ActionStatus as S;
use App\Enums\AlertType;
use App\Enums\Role;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\VerificationCheck;
use App\Models\WebsiteChangeLog;
use App\Services\Actions\ActionPageReader;
use App\Services\Actions\ActionVerifier;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Crawler\FetchOptions;
use App\Services\Crawler\FetchResult;
use App\Services\Crawler\PageParser;
use App\Services\Monitoring\VerificationService;
use App\Support\FakeSleeper;
use App\Support\Sleeper;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\ConnectsWebsite;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FakeWordPressSite;
use Tests\TestCase;

/**
 * Guide M11.2 / M11.3 on top of the current Module 10: every executed change ends proven (verified) or failed with a reason; when the website
 * confirmed the stored value (Module 10 change log `written` or `already`) but the public page still shows the old one (a cache), the change is
 * re-checked after 10 min, 1 h and 24 h; the regression guard notices a change that was undone.
 *
 * Simulated, not real: the website is Module 10's FakeWordPressSite (Http::fake) and the public page is the crawler's FakeHttpFetcher. The site is
 * built WITHOUT mirroring its pages into the fetcher, so each test decides what the public page shows (the cache).
 */
class VerificationTest extends TestCase
{
    use BuildsActions, ConnectsWebsite, CreatesProjects, RefreshDatabase;

    private FakeWordPressSite $site;

    private function html(string $title): string
    {
        return '<html><head><title>'.e($title).'</title></head><body><h1>Hi</h1></body></html>';
    }

    private function fetcher(): FakeHttpFetcher
    {
        return app(FakeHttpFetcher::class);
    }

    /**
     * A WordPress page with the meta title "Old title" (Yoast + helper plugin), an approved title change and its execution through Module 9's job
     * and Module 10's website executor.
     *
     * @param  bool  $liveFollows  the public page shows the new title as soon as WordPress stored it (false: a cached copy keeps the old one)
     * @param  string  $storedTitle  the title WordPress has before the change ("New title for A": it was already applied there)
     */
    private function executed(bool $liveFollows = true, string $storedTitle = 'Old title'): Action
    {
        $p = $this->createProject();
        $this->site = (new FakeWordPressSite($p->domain))->add(10, '/products/a', ['seo' => ['title' => $storedTitle, 'description' => '', 'canonical' => '']]);
        $this->connectWordPress($p, $this->site);
        $a = $this->makeAction($p, S::Approved);
        $this->fetcher()->addPage($a->target_ref, $this->html('Old title'));
        if ($liveFollows) {
            $this->site->beforeWrite = fn () => $this->fetcher()->addPage($a->target_ref, $this->html('New title for A'));
        }
        ExecuteActionJob::dispatchSync($a->id);

        return $a->fresh();
    }

    private function later(int $minutes): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes));
        $this->artisan('verification:run-due')->assertSuccessful();   // QUEUE_CONNECTION=sync runs the jobs now
    }

    private function log(Action $a): WebsiteChangeLog
    {
        return WebsiteChangeLog::query()->where('action_id', $a->id)->where('kind', 'execute')->latest('id')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_tc15_a_change_that_is_live_at_once_is_verified_without_rechecks(): void
    {
        $a = $this->executed();

        $this->assertSame(S::Completed, $a->status);
        $this->assertSame('verified', $a->verification_status);
        $this->assertSame('written', $this->log($a)->status);
        $run = ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->sole();
        $this->assertSame(['success', 'verified'], [$run->status, $run->verification]);
        $first = VerificationCheck::query()->where('action_id', $a->id)->sole();
        $this->assertSame(['execution', 'verified', $run->id], [$first->kind, $first->status, $first->action_run_id]);
        $this->assertSame(['verified', 'verified'], [$first->result['outcome'], $first->result['verification']]);
        $this->assertNotSame('', (string) $first->result['note']);
        $this->assertSame(0, VerificationCheck::query()->where('kind', 'recheck')->count(), 'a proven change needs no re-check');
    }

    public function test_a_cached_page_is_rechecked_after_10_min_1_h_and_24_h_and_verified_when_the_cache_expires(): void
    {
        $start = now()->toImmutable();
        $a = $this->executed(liveFollows: false);

        $this->assertSame(S::Completed, $a->status, 'Module 10 wrote the value and read it back');
        $this->assertSame('written', $this->log($a)->status);
        $this->assertSame('New title for A', $this->site->items[10]['seo']['title']);
        $this->assertSame('pending', $a->verification_status);
        $first = VerificationCheck::query()->where('kind', 'execution')->sole();
        $this->assertSame(['mismatch', 'failed', 'pending'], [$first->status, $first->result['outcome'], $first->result['verification']]);
        $planned = VerificationCheck::query()->where('kind', 'recheck')->where('status', 'pending')->orderBy('scheduled_for')->get();
        $this->assertSame([10, 60, 1440], $planned->map(fn (VerificationCheck $c) => (int) round($start->diffInMinutes($c->scheduled_for, true)))->all());

        $this->later(11);   // still the cached page
        $this->assertSame('pending', $a->fresh()->verification_status);
        $this->assertSame(1, VerificationCheck::query()->where('kind', 'recheck')->where('status', 'mismatch')->count());

        $this->fetcher()->addPage($a->target_ref, $this->html('New title for A'));   // the cache expired
        $this->later(60);
        $a->refresh();
        $this->assertSame('verified', $a->verification_status);
        $this->assertSame('verified', ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->value('verification'));
        $proof = VerificationCheck::query()->where('kind', 'recheck')->where('status', 'verified')->sole();
        $this->assertSame(['verified', 'pending'], [$proof->result['verification'], $proof->result['previous_verification']]);
        $this->assertSame(0, VerificationCheck::query()->where('status', 'pending')->count(), 'the remaining re-check is cancelled');
        $this->assertSame(1, VerificationCheck::query()->where('status', 'cancelled')->count());
        $this->assertTrue(AuditLog::query()->where('event', 'action.verified')->where('subject_id', $a->id)->exists());
    }

    public function test_already_applied_on_the_website_counts_as_confirmed_and_is_rechecked(): void
    {
        $a = $this->executed(liveFollows: false, storedTitle: 'New title for A');

        $this->assertSame('already', $this->log($a)->status, 'nothing was written: WordPress already had the value');
        $this->assertSame([], $this->site->writes);
        $this->assertSame(S::Completed, $a->status);
        $this->assertSame('pending', $a->verification_status);
        $this->assertSame(3, VerificationCheck::query()->where('kind', 'recheck')->where('status', 'pending')->count());
    }

    public function test_a_change_that_never_shows_fails_verification_with_a_reason_and_an_alert(): void
    {
        $a = $this->executed(liveFollows: false);
        $this->later(11);
        $this->later(60);
        $this->later(1440);
        $a->refresh();

        $this->assertSame(S::Completed, $a->status, 'Module 9 has no completed → failed edge; the verification carries the failure');
        $this->assertSame('failed', $a->verification_status);
        $this->assertStringContainsString('Old title', (string) $a->verification_note);
        $this->assertSame('failed', ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->value('verification'));
        $last = VerificationCheck::query()->where('kind', 'recheck')->orderByDesc('scheduled_for')->first();
        $this->assertSame(['mismatch', 'failed', 'pending'], [$last->status, $last->result['verification'], $last->result['previous_verification']]);
        $this->assertTrue(AuditLog::query()->where('event', 'action.verification_failed')->where('subject_id', $a->id)->exists());
        $alert = Alert::query()->where('type', AlertType::VerificationFailed->value)->sole();
        $this->assertSame($a->id, $alert->data['action_id']);
    }

    public function test_an_unreachable_page_is_rechecked_then_resolved_either_way(): void
    {
        $a = $this->executed(liveFollows: false);
        $this->fetcher()->addError($a->target_ref, FetchResult::ERR_TIMEOUT);
        $this->later(11);
        $this->assertSame(1, VerificationCheck::query()->where('kind', 'recheck')->where('status', 'unreachable')->count());
        $this->fetcher()->addPage($a->target_ref, $this->html('New title for A'));
        $this->later(60);
        $this->assertSame('verified', $a->fresh()->verification_status);
    }

    public function test_without_website_confirmation_a_mismatch_still_fails_the_action_at_once(): void
    {
        // Module 9 behaviour kept: an executor that leaves no Module 10 change log, and a page that does not show the change.
        $p = $this->createProject();
        $a = $this->makeAction($p, S::Approved);
        $this->fakeExecutor();
        $this->fetcher()->addPage($a->target_ref, $this->html('Old title'));
        ExecuteActionJob::dispatchSync($a->id);

        $this->assertSame(S::Failed, $a->fresh()->status);
        $this->assertSame(0, VerificationCheck::query()->count());
    }

    public function test_only_written_and_already_logs_of_the_same_run_confirm_the_website(): void
    {
        $p = $this->createProject();
        $a = $this->makeAction($p, S::Approved);
        $run = ActionRun::query()->create(['action_id' => $a->id, 'kind' => 'execute', 'status' => 'running', 'started_at' => now()]);
        $other = ActionRun::query()->create(['action_id' => $a->id, 'kind' => 'execute', 'status' => 'failed', 'started_at' => now()]);
        $write = fn (ActionRun $r, string $status) => WebsiteChangeLog::query()->create(['project_id' => $p->id, 'action_id' => $a->id, 'action_run_id' => $r->id,
            'kind' => 'execute', 'provider' => 'wordpress', 'status' => $status, 'idempotency_key' => hash('sha256', uniqid('', true))]);

        $this->assertFalse(VerificationService::confirmedByWebsite($a, $run), 'no log: no confirmation');
        $write($other, 'written');
        $this->assertFalse(VerificationService::confirmedByWebsite($a, $run), 'a log of another run does not count');
        foreach (['pending', 'refused', 'failed', 'unknown', 'ignored'] as $status) {
            $write($run, $status);
            $this->assertFalse(VerificationService::confirmedByWebsite($a, $run), $status);
        }
        foreach (['written', 'already'] as $status) {
            $write($run, $status);
            $this->assertTrue(VerificationService::confirmedByWebsite($a, $run), $status);
        }
        $write($run, 'unknown');
        $this->assertFalse(VerificationService::confirmedByWebsite($a, $run), 'the latest log of the run decides');
    }

    public function test_a_problem_with_the_verification_records_never_fails_an_applied_change(): void
    {
        Exceptions::fake();
        $this->mock(VerificationService::class)->shouldReceive('recordExecutionCheck')->once()->andThrow(new RuntimeException('verification_checks unavailable'));

        $a = $this->executed();

        $this->assertSame(S::Completed, $a->status);
        $this->assertSame('verified', $a->verification_status);
        $this->assertSame('success', ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->value('status'));
        $this->assertSame('written', $this->log($a)->status);
        Exceptions::assertReported(RuntimeException::class);
    }

    /** A genuine MySQL error (unknown table, SQLSTATE 42S02) inside the insert of the given kinds of check. Read-only: no schema change. */
    private function breakChecks(string ...$kinds): void
    {
        VerificationCheck::creating(function (VerificationCheck $c) use ($kinds) {
            if (in_array($c->kind, $kinds, true)) {
                DB::select('select * from verification_test_no_such_table');
            }
        });
    }

    public function test_when_the_immediate_record_cannot_be_saved_the_rechecks_are_still_planned(): void
    {
        Exceptions::fake();
        Log::spy();
        $this->breakChecks('execution');

        $a = $this->executed(liveFollows: false);

        $this->assertSame([S::Completed, 'pending'], [$a->status, $a->verification_status]);
        $this->assertSame('success', ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->value('status'));
        $this->assertSame(0, VerificationCheck::query()->where('kind', 'execution')->count());
        $this->assertSame(3, VerificationCheck::query()->where('kind', 'recheck')->where('status', 'pending')->count());
        $this->assertStringNotContainsString('could not be planned', (string) $a->verification_note);
        Exceptions::assertReported(QueryException::class);
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($m, $ctx) => str_contains($m, 'right after the write') && $ctx['action_id'] === $a->id);

        $this->fetcher()->addPage($a->target_ref, $this->html('New title for A'));
        $this->later(11);
        $this->assertSame('verified', $a->fresh()->verification_status, 'the planned re-checks still prove the change');
    }

    public function test_when_no_check_can_be_saved_nothing_claims_rechecks_and_re_check_now_still_works(): void
    {
        Exceptions::fake();
        Log::spy();
        $this->breakChecks('execution', 'recheck');

        $a = $this->executed(liveFollows: false);

        $this->assertSame([S::Completed, 'pending'], [$a->status, $a->verification_status], 'completed, verification status unchanged');
        $run = ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->sole();
        $this->assertSame(['success', null], [$run->status, $run->error]);
        $this->assertSame(0, VerificationCheck::query()->count(), 'no re-check exists');
        $this->assertStringStartsWith('Automatic re-checks could not be planned', (string) $a->verification_note);
        Exceptions::assertReported(QueryException::class);
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 're-checks could not be planned'))->once();

        // The table works again: a manager proves the change by hand.
        VerificationCheck::flushEventListeners();
        $this->fetcher()->addPage($a->target_ref, $this->html('New title for A'));
        $p = $a->project;
        $this->actingAs($this->userWithRole($p, Role::SeoManager))->postJson("/projects/{$p->id}/actions/{$a->id}/recheck")->assertOk()->assertJsonPath('check', 'verified');
        $this->assertSame('verified', $a->fresh()->verification_status);
    }

    public function test_rechecks_of_one_run_are_never_planned_twice(): void
    {
        $a = $this->executed(liveFollows: false);
        $run = ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->sole();

        $this->assertSame(0, app(VerificationService::class)->scheduleRechecks($a, $run));
        $this->assertSame(3, VerificationCheck::query()->where('kind', 'recheck')->count());
    }

    public function test_tests_run_without_the_verification_delay(): void
    {
        $this->assertSame(0, config('seo.verification.delay_seconds'), 'phpunit.xml sets SEO_VERIFICATION_DELAY_SECONDS=0');
        $this->app->instance(Sleeper::class, $sleeper = new FakeSleeper);
        $this->assertSame('verified', $this->executed()->verification_status, 'the live check still runs');
        $this->assertSame([], $sleeper->sleeps);
    }

    public function test_the_live_check_waits_the_configured_delay(): void
    {
        config(['seo.verification.delay_seconds' => 5]);   // the production default
        $this->app->instance(Sleeper::class, $sleeper = new FakeSleeper);
        $this->assertSame('verified', $this->executed()->verification_status);
        $this->assertSame([5000], $sleeper->sleeps);
    }

    public function test_the_regression_guard_flags_a_reverted_change_and_clears_when_it_is_back(): void
    {
        $a = $this->executed();
        $this->assertSame('verified', $a->verification_status);

        $this->fetcher()->addPage($a->target_ref, $this->html('Old title'));   // someone undid it on the website
        $this->artisan('monitor:recheck-actions')->assertSuccessful();
        $a->refresh();
        $this->assertSame('reverted', $a->verification_status);
        $this->assertSame(S::Completed, $a->status);
        $alert = Alert::query()->where('type', AlertType::ActionReverted->value)->sole();
        $this->assertTrue(AuditLog::query()->where('event', 'action.reverted')->exists());
        $guard = VerificationCheck::query()->where('kind', 'regression')->sole();
        $this->assertSame(['reverted', 'verified'], [$guard->result['verification'], $guard->result['previous_verification']]);

        $this->fetcher()->addPage($a->target_ref, $this->html('New title for A'));
        $this->artisan('monitor:recheck-actions')->assertSuccessful();
        $this->assertSame('verified', $a->fresh()->verification_status);
        $this->assertSame('resolved', $alert->fresh()->status);
    }

    public function test_the_guard_ignores_old_and_rolled_back_changes(): void
    {
        $a = $this->executed();
        $a->forceFill(['completed_at' => now()->subDays(45)])->save();   // outside the 30-day guard
        $this->artisan('monitor:recheck-actions')->assertSuccessful();
        $this->assertSame(0, VerificationCheck::query()->where('kind', 'regression')->count());

        $a->forceFill(['completed_at' => now(), 'rolled_back_at' => now()])->save();   // inside it, but rolled back (Module 10 sets rolled_back_at)
        $this->artisan('monitor:recheck-actions')->assertSuccessful();
        $this->assertSame(0, VerificationCheck::query()->where('kind', 'regression')->count());

        $a->forceFill(['rolled_back_at' => null])->save();   // control: the same change is guarded when neither applies
        $this->artisan('monitor:recheck-actions')->assertSuccessful();
        $this->assertSame(1, VerificationCheck::query()->where('kind', 'regression')->count());
    }

    public function test_recheck_now_is_for_managers_and_concludes_at_once(): void
    {
        $a = $this->executed(liveFollows: false);
        $p = $a->project;
        $this->actingAs($this->userWithRole($p, Role::Editor))->postJson("/projects/{$p->id}/actions/{$a->id}/recheck")->assertForbidden();
        $this->actingAs($this->userWithRole($p, Role::SeoManager))->postJson("/projects/{$p->id}/actions/{$a->id}/recheck")->assertOk()->assertJsonPath('check', 'mismatch');
        $this->assertSame('failed', $a->fresh()->verification_status, 'a person looked: no need to wait for the planned re-checks');
        $this->assertSame(0, VerificationCheck::query()->where('status', 'pending')->count());

        $this->fetcher()->addPage($a->target_ref, $this->html('New title for A'));
        $this->actingAs($p->owner)->postJson("/projects/{$p->id}/actions/{$a->id}/recheck")->assertOk()->assertJsonPath('check', 'verified')
            ->assertJsonPath('ac.meta.pagination.total', 1);
        $this->assertSame('verified', $a->fresh()->verification_status);
        $this->assertSame('resolved', Alert::query()->where('type', AlertType::VerificationFailed->value)->sole()->status);

        $pending = $this->makeAction($p, S::Approved, ['target_ref' => 'https://'.$p->domain.'/products/z']);
        $this->actingAs($p->owner)->postJson("/projects/{$p->id}/actions/{$pending->id}/recheck")->assertStatus(422);
    }

    public function test_verification_fetches_ask_for_a_fresh_copy(): void
    {
        $p = $this->createProject();
        $a = $this->makeAction($p, S::Approved);
        $spy = new class($this->fetcher()->addPage($a->target_ref, $this->html('x'))) implements HttpFetcher
        {
            /** @var array<string, string>|null */
            public ?array $seen = null;

            public function __construct(private FakeHttpFetcher $inner) {}

            public function fetch(string $url, ?FetchOptions $options = null): FetchResult
            {
                $this->seen = $options?->headers;

                return $this->inner->fetch($url, $options);
            }
        };
        (new ActionVerifier(new ActionPageReader($spy, app(PageParser::class))))->verify($a);
        $this->assertSame('no-cache', $spy->seen['Cache-Control'] ?? null);
    }
}
