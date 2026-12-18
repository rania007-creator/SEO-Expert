<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\PlatformAlertType;
use App\Models\PlatformAlert;
use App\Models\PlatformAlertPreference;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Support\Collection;

/**
 * Platform alerts (FR-40, FR-52). Same pattern as project alerts (grouping by fingerprint inside a window and a storm
 * cap) but separate tables: project alerts are project data, platform alerts are not.
 */
class PlatformAlertService
{
    public function __construct(private SettingsRepository $settings, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  never put secrets or project data here
     */
    public function raise(PlatformAlertType $type, string $title, string $message, array $data, string $fingerprintSeed): PlatformAlert
    {
        $now = Clock::now();
        $fingerprint = sha1($type->value.'|'.$fingerprintSeed);
        $window = (int) $this->settings->get('alerts.grouping_window_minutes');

        $existing = PlatformAlert::query()->where('fingerprint', $fingerprint)->where('status', '!=', 'resolved')
            ->where('last_triggered_at', '>=', $now->copy()->subMinutes($window))->latest('id')->first();
        if ($existing) {
            $existing->forceFill(['occurrences' => $existing->occurrences + 1, 'last_triggered_at' => $now])->save();

            return $existing;
        }

        // Storm cap: beyond the cap new alerts are folded into the latest alert of the same type.
        $recent = PlatformAlert::query()->where('first_triggered_at', '>=', $now->copy()->subHour())->count();
        if ($recent >= (int) config('seo.admin.alert_storm_cap_per_hour', 20)) {
            $latest = PlatformAlert::query()->where('type', $type->value)->latest('id')->first();
            if ($latest) {
                $latest->forceFill(['occurrences' => $latest->occurrences + 1, 'last_triggered_at' => $now])->save();

                return $latest;
            }
        }

        $alert = PlatformAlert::create([
            'type' => $type->value, 'severity' => 'warning', 'title' => mb_substr($title, 0, 250), 'message' => mb_substr($message, 0, 500),
            'data' => $data ?: null, 'fingerprint' => $fingerprint, 'status' => 'open', 'occurrences' => 1,
            'first_triggered_at' => $now, 'last_triggered_at' => $now,
        ]);
        $this->email($alert);
        app(AdminNotifier::class)->platformAlert($alert);

        return $alert;
    }

    public function acknowledge(PlatformAlert $alert, User $actor): PlatformAlert
    {
        if ($alert->status !== 'open') {
            return $alert;
        }
        $alert->forceFill(['status' => 'acknowledged', 'acknowledged_by' => $actor->id])->save();
        $this->audit->log('platform_alert.acknowledged', null, ['status' => 'open'], ['status' => 'acknowledged'], ['alert_id' => $alert->id], $alert, $actor);

        return $alert;
    }

    public function resolve(PlatformAlert $alert, User $actor): PlatformAlert
    {
        if ($alert->status === 'resolved') {
            return $alert;
        }
        $before = $alert->status;
        $alert->forceFill(['status' => 'resolved', 'acknowledged_by' => $alert->acknowledged_by ?? $actor->id])->save();
        $this->audit->log('platform_alert.resolved', null, ['status' => $before], ['status' => 'resolved'], ['alert_id' => $alert->id], $alert, $actor);

        return $alert;
    }

    /** @return Collection<int, User> active Super Admins */
    public function recipients(): Collection
    {
        return User::query()->where('is_super_admin', true)->whereNull('suspended_at')->get();
    }

    public function wants(User $user, PlatformAlertType $type, string $channel): bool
    {
        $pref = PlatformAlertPreference::query()->where('user_id', $user->id)->where('type', $type->value)->first();

        return $pref ? (bool) $pref->{$channel.'_enabled'} : true;
    }

    /** @param  array<string, array{email?: bool, in_app?: bool}>  $choices keyed by alert type value */
    public function savePreferences(User $user, array $choices): void
    {
        foreach (PlatformAlertType::cases() as $type) {
            PlatformAlertPreference::query()->updateOrCreate(
                ['user_id' => $user->id, 'type' => $type->value],
                ['email_enabled' => (bool) ($choices[$type->value]['email'] ?? false), 'in_app_enabled' => (bool) ($choices[$type->value]['in_app'] ?? false)],
            );
        }
    }

    /** @return list<string> alert types shown in the application to this user */
    public function visibleTypes(User $user): array
    {
        return collect(PlatformAlertType::cases())->filter(fn ($t) => $this->wants($user, $t, 'in_app'))->map->value->values()->all();
    }

    private function email(PlatformAlert $alert): void
    {
        if (! $this->settings->get('alerts.email_enabled')) {
            return; // in-app only
        }
        foreach ($this->recipients() as $user) {
            if ($user->email_verified_at !== null && $this->wants($user, $alert->type, 'email')) {
                $user->notify(new PlatformAlertNotification($alert));
            }
        }
    }
}
