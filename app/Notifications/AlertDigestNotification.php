<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Alert;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Daily alert summary e-mail (Module 11, queued). Titles and status only, plus a link. */
class AlertDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<Alert> $alerts */
    public function __construct(public Project $project, public array $alerts)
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
        $mail = (new MailMessage)->subject(__('Daily alert summary: :p', ['p' => $this->project->name]))
            ->line(trans_choice('{1} One alert in the last 24 hours:|[2,*] :count alerts in the last 24 hours:', count($this->alerts)));
        foreach ($this->alerts as $a) {
            $mail->line('• ['.$a->severity->label().'] '.$a->title.' ('.$a->status.')');
        }

        return $mail->action(__('Open the alerts'), route('alerts.index', ['project' => $this->project->id]));
    }
}
