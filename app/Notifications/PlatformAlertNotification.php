<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\PlatformAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Platform alert email (FR-52). Contains only the type, time, a short message and a link: never secrets, tokens,
 * stack traces or project data. Queued on the default queue; the in-app alert is kept if mail keeps failing.
 */
class PlatformAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public PlatformAlert $alert)
    {
        $this->onQueue('default');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $type = Str::headline($this->alert->type->value);

        return (new MailMessage)
            ->subject(config('app.name').' alert: '.$type)
            ->line('Type: '.$type)
            ->line('Time: '.$this->alert->first_triggered_at->utc()->format('Y-m-d H:i').' UTC')
            ->line($this->alert->message)
            ->action('Open alerts', route('admin.alerts'));
    }
}
