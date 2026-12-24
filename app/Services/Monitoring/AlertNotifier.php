<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\Role;
use App\Models\Alert;
use App\Models\User;
use App\Notifications\AlertMailNotification;
use App\Notifications\AlertNotification;

/** Tells the project members about a new or re-opened alert, following each member's preferences (in-app now, e-mail queued). */
class AlertNotifier
{
    public function __construct(private AlertPreferences $preferences) {}

    public function notify(Alert $alert): void
    {
        $project = $alert->project;
        $roles = $project->memberships()->pluck('role', 'user_id');
        foreach ($project->members()->get() as $user) {
            /** @var User $user */
            $raw = $roles[$user->id] ?? null;
            $role = $raw instanceof Role ? $raw : Role::tryFrom((string) $raw);
            $p = $this->preferences->for($user, $project, $alert->type, $alert->severity, $role);
            if ($p['in_app']) {
                $user->notify(new AlertNotification($alert));
            }
            if ($p['email'] && ! $p['digest']) {
                $user->notify(new AlertMailNotification($alert));
            }
        }
    }
}
