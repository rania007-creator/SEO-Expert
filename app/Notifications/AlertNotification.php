<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Alert;
use Illuminate\Notifications\Notification;

/** In-app notice of a project alert (Module 11, database channel, written at once). Same data shape as the other project notifications. */
class AlertNotification extends Notification
{
    public function __construct(public Alert $alert) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'alert.'.$this->alert->type->value, 'project_id' => $this->alert->project_id, 'alert_id' => $this->alert->id,
            'severity' => $this->alert->severity->value, 'message' => $this->alert->title,
            'url' => route('alerts.index', ['project' => $this->alert->project_id, 'open' => $this->alert->id]),
        ];
    }
}
