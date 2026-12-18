<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\PlatformAlert;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Throwable;

/**
 * In-app notifications of the Super Admins. Uses the application's existing database notifications table (the same
 * one the audit notifications use), so the bell shows one list. Never throws: a notification must not break its cause.
 */
class AdminNotifier
{
    public function __construct(private PlatformAlertService $alerts) {}

    /** @param  array<string, mixed>  $extra */
    public function push(User $admin, string $kind, string $title, string $message, ?string $url = null, array $extra = []): void
    {
        try {
            DatabaseNotification::query()->create([
                'id' => (string) Str::uuid(),
                'type' => 'admin.'.$kind,
                'notifiable_type' => User::class,
                'notifiable_id' => $admin->id,
                'data' => ['kind' => $kind, 'title' => $title, 'message' => $message, 'url' => $url] + $extra,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function registrationPending(User $user): void
    {
        foreach ($this->alerts->recipients() as $admin) {
            $this->push($admin, 'registration_pending', 'New registration awaiting approval',
                $user->name.' ('.$user->email.') registered and needs your approval before signing in.',
                route('admin.users.show', $user), ['user_id' => $user->id]);
        }
    }

    public function platformAlert(PlatformAlert $alert): void
    {
        foreach ($this->alerts->recipients() as $admin) {
            if ($this->alerts->wants($admin, $alert->type, 'in_app')) {
                $this->push($admin, 'platform_alert', $alert->title, $alert->message, route('admin.alerts', ['status' => 'open']), ['alert_id' => $alert->id]);
            }
        }
    }
}
