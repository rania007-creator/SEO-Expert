<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A generated PDF report of one project (Module 12, guide M12.4–M12.6). The file is on the private disk and only reachable through the
 * authorized download route or a share link; the share token itself is never stored, only its SHA-256 hash.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id
 * @property string $title
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property ReportStatus $status
 * @property list<string> $sections
 * @property string|null $notes
 * @property string|null $file_path
 * @property int|null $file_size
 * @property int|null $pages
 * @property string|null $share_token_hash
 * @property Carbon|null $share_expires_at
 * @property int $share_views
 * @property array<string, mixed>|null $branding
 * @property array<string, mixed>|null $schedule
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read Project $project
 */
class Report extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['share_token_hash'];

    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class, 'sections' => 'array', 'branding' => 'array', 'schedule' => 'array',
            'period_start' => 'date', 'period_end' => 'date', 'share_expires_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inFlight(): bool
    {
        return in_array($this->status, [ReportStatus::Queued, ReportStatus::Generating], true);
    }

    public function shareActive(): bool
    {
        return $this->share_token_hash !== null && $this->share_expires_at !== null && $this->share_expires_at->isFuture();
    }

    /** A readable download name: seo-report-example.com-2026-11-01-to-2026-11-30.pdf */
    public function filename(): string
    {
        $domain = preg_replace('/[^a-z0-9.-]+/i', '-', (string) $this->project->domain);

        return 'seo-report-'.trim((string) $domain, '-').'-'.$this->period_start->toDateString().'-to-'.$this->period_end->toDateString().'.pdf';
    }
}
