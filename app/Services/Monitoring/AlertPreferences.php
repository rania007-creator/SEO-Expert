<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\Role;
use App\Models\AlertPreference;
use App\Models\Project;
use App\Models\User;

/**
 * Who is told about an alert and how (guide M11.7). A row for the type wins over the user's project default ('*'); without rows:
 *  - in the app: every member, every alert;
 *  - by e-mail: owners and SEO managers, critical alerts only (everyone can switch e-mail on or off per type).
 * The '*' row also holds the daily-digest choice: with it, single alert e-mails are replaced by one summary a day.
 */
class AlertPreferences
{
    /** @return array{in_app: bool, email: bool, digest: bool} */
    public function for(User $user, Project $project, AlertType $type, AlertSeverity $severity, ?Role $role): array
    {
        $rows = AlertPreference::query()->where('user_id', $user->id)->where('project_id', $project->id)->whereIn('type', [$type->value, '*'])->get()->keyBy('type');
        $own = $rows->get($type->value);
        $default = $rows->get('*');
        $digest = (bool) ($default->digest ?? false);
        $emailByDefault = $severity === AlertSeverity::Critical && in_array($role, [Role::Owner, Role::SeoManager], true);

        return [
            'in_app' => (bool) ($own->in_app_enabled ?? $default->in_app_enabled ?? true),
            'email' => (bool) ($own->email_enabled ?? $default->email_enabled ?? $emailByDefault),
            'digest' => $digest,
        ];
    }

    /**
     * The user's settings for the preferences page: one entry per type with the effective in-app and e-mail choice for a warning-level alert.
     *
     * @return array{digest: bool, types: list<array{type: string, label: string, in_app: bool, email: bool}>}
     */
    public function page(User $user, Project $project, ?Role $role): array
    {
        $rows = AlertPreference::query()->where('user_id', $user->id)->where('project_id', $project->id)->get()->keyBy('type');
        $default = $rows->get('*');
        $types = [];
        foreach (AlertType::cases() as $t) {
            $own = $rows->get($t->value);
            $types[] = ['type' => $t->value, 'label' => $t->label(),
                'in_app' => (bool) ($own->in_app_enabled ?? $default->in_app_enabled ?? true),
                'email' => (bool) ($own->email_enabled ?? $default->email_enabled ?? false)];
        }

        return ['digest' => (bool) ($default->digest ?? false), 'types' => $types];
    }

    /** @param array<string, array{in_app: bool, email: bool}> $types */
    public function save(User $user, Project $project, array $types, bool $digest): void
    {
        foreach ($types as $type => $v) {
            if (AlertType::tryFrom($type) === null) {
                continue;
            }
            AlertPreference::query()->updateOrCreate(['user_id' => $user->id, 'project_id' => $project->id, 'type' => $type], ['in_app_enabled' => $v['in_app'], 'email_enabled' => $v['email']]);
        }
        AlertPreference::query()->updateOrCreate(['user_id' => $user->id, 'project_id' => $project->id, 'type' => '*'], ['digest' => $digest]);
    }
}
