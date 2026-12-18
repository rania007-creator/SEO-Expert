<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail for a project alert (Module 11). Queued. It carries only the title, the short message, the project name and a link: no evidence,
 * no URLs of the site's pages beyond what the title says, no credentials.
 */
class AlertMailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Alert $alert)
    {
        $this->onQueue('default');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->alert;

        return (new MailMessage)
            ->subject('['.$a->severity->label().'] '.$a->title)
            ->line(__('Project: :p', ['p' => $a->project->name]))
            ->line($a->message)
            ->action(__('Open the alert'), route('alerts.index', ['project' => $a->project_id, 'open' => $a->id]))
            ->line(__('You can change which alerts you receive by e-mail on the Alerts page (Notification settings).'));
    }
}
