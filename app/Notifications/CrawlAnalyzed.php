<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Crawl;
use Illuminate\Notifications\Notification;

/** In-app notification: the audit of a crawl is ready. */
class CrawlAnalyzed extends Notification
{
    public function __construct(private Crawl $crawl, private ?int $score, private int $criticalIssues) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'audit.completed',
            'project_id' => $this->crawl->project_id,
            'crawl_id' => $this->crawl->id,
            'score' => $this->score,
            'critical_issues' => $this->criticalIssues,
            'message' => $this->criticalIssues > 0
                ? "The audit of crawl #{$this->crawl->id} is ready: {$this->criticalIssues} critical issue(s) need attention."
                : "The audit of crawl #{$this->crawl->id} is ready: no critical issues found.",
        ];
    }
}
