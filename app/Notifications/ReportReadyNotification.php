<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail for a scheduled report (guide M12.6): a LINK to the Reports page of the project, never the PDF itself. The link needs a signed-in member,
 * so forwarding the e-mail gives nobody else access. Queued.
 */
class ReportReadyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Report $report)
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
        $r = $this->report;

        return (new MailMessage)
            ->subject(__('Your report is ready: :t', ['t' => $r->title]))
            ->line(__('Project: :p', ['p' => $r->project->name]))
            ->line(__('Period: :a – :b', ['a' => $r->period_start->toFormattedDateString(), 'b' => $r->period_end->toFormattedDateString()]))
            ->action(__('Open the report'), route('reports.index', ['project' => $r->project_id, 'report' => $r->id]))
            ->line(__('You receive this because you chose to get scheduled reports by e-mail. You can turn it off on the Reports page.'));
    }
}
