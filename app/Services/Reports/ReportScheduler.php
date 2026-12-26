<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\AlertPreference;
use App\Models\Project;
use App\Models\ReportSchedule;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Scheduled reports (guide M12.6): weekly (a weekday) or monthly (day 1–28), at a time in UTC. `reports:run-scheduled` creates the due
 * reports; each schedule is claimed with a compare-and-set on next_run_at, so two scheduler runs never create the same report twice.
 * The e-mail opt-in is the member's own choice, kept in Module 11's alert_preferences under type `report` (email_enabled); the default is out.
 */
class ReportScheduler
{
    public const PREFERENCE_TYPE = 'report';

    public function __construct(private ReportService $reports) {}

    public static function nextRun(ReportSchedule $s, ?CarbonImmutable $after = null): CarbonImmutable
    {
        $after ??= CarbonImmutable::instance(Clock::now())->utc();
        [$h, $m] = array_map('intval', explode(':', $s->time));
        if ($s->frequency === 'weekly') {
            $candidate = $after->setTime($h, $m);
            $target = array_search($s->day, ReportSchedule::WEEKDAYS, true) + 1;   // ISO: 1 = Monday
            $candidate = $candidate->addDays(($target - $candidate->dayOfWeekIso + 7) % 7);
            if ($candidate->lte($after)) {
                $candidate = $candidate->addWeek();
            }

            return $candidate;
        }
        $day = max(1, min(28, (int) $s->day));
        $candidate = $after->startOfMonth()->setDay($day)->setTime($h, $m);

        return $candidate->lte($after) ? $after->startOfMonth()->addMonthNoOverflow()->setDay($day)->setTime($h, $m) : $candidate;
    }

    /** The period a run covers: the 7 days before the run day (weekly) or the previous calendar month (monthly). @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function period(ReportSchedule $s, CarbonImmutable $runAt): array
    {
        if ($s->frequency === 'weekly') {
            return [$runAt->startOfDay()->subDays(7), $runAt->startOfDay()->subDay()];
        }
        $prev = $runAt->startOfMonth()->subMonthNoOverflow();

        return [$prev->startOfMonth(), $prev->endOfMonth()->startOfDay()];
    }

    /** @return int reports created */
    public function runDue(): int
    {
        $now = CarbonImmutable::instance(Clock::now());
        $n = 0;
        ReportSchedule::query()->with('project')->where('active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', $now)->orderBy('next_run_at')->limit(100)->get()
            ->each(function (ReportSchedule $s) use ($now, &$n) {
                $due = CarbonImmutable::instance($s->next_run_at);
                $next = self::nextRun($s, $now);
                $claimed = ReportSchedule::query()->whereKey($s->id)->where('next_run_at', $s->next_run_at)->update(['next_run_at' => $next, 'last_run_at' => $now]);
                if ($claimed !== 1 || $s->project === null || ! $s->project->isVerified()) {
                    return;
                }
                [$from, $to] = self::period($s, $due);
                try {
                    $this->reports->create($s->project, null, [
                        'title' => mb_substr($s->title.' — '.($s->frequency === 'weekly' ? $from->format('M j').' – '.$to->format('M j, Y') : $from->format('F Y')), 0, 120),
                        'period_start' => $from->toDateString(), 'period_end' => $to->toDateString(), 'sections' => (array) $s->sections,
                    ], $s);
                    $n++;
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $n;
    }

    /** Members of the project chosen on the schedule who opted in to report e-mails. @param list<int> $ids @return Collection<int, \App\Models\User> */
    public function recipients(Project $project, array $ids): Collection
    {
        $optedIn = AlertPreference::query()->where('project_id', $project->id)->where('type', self::PREFERENCE_TYPE)->where('email_enabled', true)->pluck('user_id')->all();

        return $project->members()->whereIn('users.id', array_intersect(array_map('intval', $ids), array_map('intval', $optedIn)))->get();
    }

    public static function optedIn(int $userId, Project $project): bool
    {
        return AlertPreference::query()->where('user_id', $userId)->where('project_id', $project->id)->where('type', self::PREFERENCE_TYPE)->where('email_enabled', true)->exists();
    }

    public static function setOptIn(int $userId, Project $project, bool $on): void
    {
        AlertPreference::query()->updateOrCreate(['user_id' => $userId, 'project_id' => $project->id, 'type' => self::PREFERENCE_TYPE], ['email_enabled' => $on, 'in_app_enabled' => false]);
    }
}
