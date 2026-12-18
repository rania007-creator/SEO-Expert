<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Action;
use Illuminate\Notifications\Notification;

/** In-app notification about an action: assigned to you, decided, completed or failed. */
class ActionNotification extends Notification
{
    public function __construct(private Action $action, private string $kind, private string $message) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'action.'.$this->kind, 'project_id' => $this->action->project_id, 'action_id' => $this->action->id, 'message' => $this->message];
    }
}
