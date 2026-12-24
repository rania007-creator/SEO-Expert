<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\Alert;
use App\Models\Project;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of project alerts (guide M11.7).
 *
 *  - One cause = one alert: the fingerprint is type + a seed chosen by the rule (e.g. the action id). While an alert with that fingerprint is not
 *    resolved, raising it again only updates it. `occurrences` grows when the rule reports a new occurrence key (another failed attempt, another day
 *    of a traffic drop), not on every evaluation of a lasting condition.
 *  - Flapping: a cause that comes back within `grouping_window_minutes` of being resolved re-opens the same alert instead of creating a new one.
 *  - Storm cap: beyond `storm_cap_per_hour` new alerts per project, a new cause is folded into the latest open alert of the same type (no
 *    notification), so a bad day produces a handful of alerts, not hundreds.
 *  - Notifications go out only when an alert is created or re-opened.
 */
class AlertService
{
    public function __construct(private AlertNotifier $notifier, private AuditLogger $audit) {}

    /** @param array<string, mixed> $data evidence shown on the alert; never credentials */
    public function raise(Project $project, AlertType $type, AlertSeverity $severity, string $title, string $message, array $data, string $seed, ?string $occurrence = null): Alert
    {
        $now = Clock::now();
        $fingerprint = sha1($type->value.'|'.$seed);
        $data = $data + ['occurrence' => $occurrence];
        $notify = false;

        $alert = DB::transaction(function () use ($project, $type, $severity, $title, $message, $data, $fingerprint, $occurrence, $now, &$notify): Alert {
            $current = Alert::query()->where('project_id', $project->id)->where('fingerprint', $fingerprint)->where('status', '!=', 'resolved')->lockForUpdate()->latest('id')->first();
            if ($current !== null) {
                $new = $occurrence !== null && ($current->data['occurrence'] ?? null) !== $occurrence;
                $current->forceFill([
                    'title' => $this->clip($title, 250), 'message' => $this->clip($message, 1000), 'data' => $data, 'last_triggered_at' => $now,
                    'severity' => $this->higher($current->severity, $severity)->value, 'occurrences' => $current->occurrences + ($new ? 1 : 0),
                ])->save();

                return $current;
            }

            $window = (int) config('seo.alerts.grouping_window_minutes', 60);
            $recent = Alert::query()->where('project_id', $project->id)->where('fingerprint', $fingerprint)->where('status', 'resolved')
                ->where('resolved_at', '>=', $now->copy()->subMinutes($window))->lockForUpdate()->latest('id')->first();
            if ($recent !== null) {   // flapping: the same cause is back shortly after it cleared
                $recent->forceFill(['title' => $this->clip($title, 250), 'message' => $this->clip($message, 1000), 'data' => $data, 'last_triggered_at' => $now,
                    'severity' => $severity->value, 'occurrences' => $recent->occurrences + 1, 'resolved_at' => null, 'resolved_by' => null, 'auto_resolved' => false])->save();
                $recent->forceFill(['status' => 'open'])->save();
                $notify = true;

                return $recent;
            }

            $created = Alert::query()->where('project_id', $project->id)->where('first_triggered_at', '>=', $now->copy()->subHour())->count();
            if ($created >= (int) config('seo.alerts.storm_cap_per_hour', 10)) {
                $latest = Alert::query()->where('project_id', $project->id)->where('type', $type->value)->where('status', '!=', 'resolved')->lockForUpdate()->latest('id')->first();
                if ($latest !== null) {
                    $folded = (array) ($latest->data ?? []);
                    $folded['folded'] = (int) ($folded['folded'] ?? 0) + 1;
                    $latest->forceFill(['occurrences' => $latest->occurrences + 1, 'last_triggered_at' => $now, 'data' => $folded])->save();

                    return $latest;
                }
            }

            $notify = true;

            $alert = new Alert;
            $alert->forceFill([
                'project_id' => $project->id, 'type' => $type->value, 'severity' => $severity->value, 'title' => $this->clip($title, 250), 'message' => $this->clip($message, 1000),
                'data' => $data, 'fingerprint' => $fingerprint, 'status' => 'open', 'first_triggered_at' => $now, 'last_triggered_at' => $now, 'occurrences' => 1,
            ])->save();

            return $alert;
        });

        if ($notify) {
            $this->notifier->notify($alert);
        }

        return $alert;
    }

    /**
     * Auto-resolve: every unresolved alert of $type whose cause is no longer reported.
     *
     * @param  list<string>  $activeSeeds
     */
    public function resolveMissing(Project $project, AlertType $type, array $activeSeeds): int
    {
        $keep = array_map(fn (string $s) => sha1($type->value.'|'.$s), $activeSeeds);
        $n = 0;
        Alert::query()->where('project_id', $project->id)->where('type', $type->value)->where('status', '!=', 'resolved')
            ->when($keep !== [], fn ($q) => $q->whereNotIn('fingerprint', $keep))->get()
            ->each(function (Alert $a) use (&$n) {
                $a->forceFill(['resolved_at' => Clock::now(), 'auto_resolved' => true])->save();
                $a->forceFill(['status' => 'resolved'])->save();
                $n++;
            });

        return $n;
    }

    /** Resolve the alert of one cause now (e.g. a change that was proven after all). */
    public function resolveCause(Project $project, AlertType $type, string $seed): void
    {
        Alert::query()->where('project_id', $project->id)->where('fingerprint', sha1($type->value.'|'.$seed))->where('status', '!=', 'resolved')->get()
            ->each(function (Alert $a) {
                $a->forceFill(['resolved_at' => Clock::now(), 'auto_resolved' => true])->save();
                $a->forceFill(['status' => 'resolved'])->save();
            });
    }

    public function acknowledge(Alert $alert, User $by): Alert
    {
        if ($alert->status !== 'open') {
            return $alert;
        }
        $alert->forceFill(['acknowledged_by' => $by->id, 'acknowledged_at' => Clock::now()])->save();
        $alert->forceFill(['status' => 'acknowledged'])->save();
        $this->audit->log('alert.acknowledged', $alert->project, ['status' => 'open'], ['status' => 'acknowledged'], ['alert_id' => $alert->id, 'type' => $alert->type->value], $alert, $by);

        return $alert;
    }

    public function resolve(Alert $alert, User $by): Alert
    {
        if ($alert->status === 'resolved') {
            return $alert;
        }
        $before = $alert->status;
        $alert->forceFill(['resolved_by' => $by->id, 'resolved_at' => Clock::now(), 'auto_resolved' => false])->save();
        $alert->forceFill(['status' => 'resolved'])->save();
        $this->audit->log('alert.resolved', $alert->project, ['status' => $before], ['status' => 'resolved'], ['alert_id' => $alert->id, 'type' => $alert->type->value], $alert, $by);

        return $alert;
    }

    private function higher(AlertSeverity $a, AlertSeverity $b): AlertSeverity
    {
        $rank = fn (AlertSeverity $s) => ['info' => 1, 'warning' => 2, 'critical' => 3][$s->value];

        return $rank($b) > $rank($a) ? $b : $a;
    }

    private function clip(string $v, int $max): string
    {
        return mb_substr(trim($v), 0, $max);
    }
}
