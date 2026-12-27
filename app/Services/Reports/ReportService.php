<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ReportStatus;
use App\Jobs\Reports\GenerateReportJob;
use App\Models\Project;
use App\Models\Report;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The life cycle of a report (guide M12.5, M12.6): create and queue, regenerate, delete, share links. A share link is a random token shown once;
 * only its SHA-256 hash is stored, it expires (default 14 days, at most 90) and can be revoked; regenerating or deleting a report revokes it.
 */
class ReportService
{
    public const DISK = 'local';

    public function __construct(private ReportBranding $branding, private AuditLogger $audit) {}

    /**
     * @param  array{title: string, period_start: string, period_end: string, sections: list<string>, notes?: ?string}  $data  validated
     *
     * @throws ValidationException when the project already has the maximum number of reports in progress
     */
    public function create(Project $project, ?User $by, array $data, ?ReportSchedule $schedule = null): Report
    {
        $report = DB::transaction(function () use ($project, $by, $data, $schedule) {
            Project::query()->whereKey($project->id)->lockForUpdate()->first();   // one creation at a time per project: the limit below holds under concurrency
            if ($schedule === null) {
                $this->assertCapacity($project);
            }

            return Report::query()->create([
                'project_id' => $project->id, 'user_id' => $by?->id, 'title' => trim($data['title']),
                'period_start' => $data['period_start'], 'period_end' => $data['period_end'],
                'status' => ReportStatus::Queued, 'sections' => ReportBuilder::order($data['sections']), 'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                'branding' => $this->branding->snapshot($project),
                'schedule' => $schedule === null ? null : ['id' => $schedule->id, 'title' => $schedule->title, 'frequency' => $schedule->frequency, 'recipients' => $schedule->recipients],
            ]);
        });
        $this->audit->logSafely('report.requested', $project, [], ['title' => $report->title, 'period' => $report->period_start->toDateString().' – '.$report->period_end->toDateString(), 'sections' => $report->sections], ['scheduled' => $schedule !== null], $report, $by);
        GenerateReportJob::dispatch($report->id);

        return $report;
    }

    /** @throws ValidationException */
    public function regenerate(Report $report, User $by): Report
    {
        if ($report->inFlight()) {
            throw ValidationException::withMessages(['report' => __('This report is still being generated.')]);
        }
        DB::transaction(function () use ($report) {
            Project::query()->whereKey($report->project_id)->lockForUpdate()->first();
            $this->assertCapacity($report->project);
            $this->deleteFile($report);
            $report->forceFill(['status' => ReportStatus::Queued, 'error' => null, 'file_path' => null, 'file_size' => null, 'pages' => null, 'started_at' => null, 'finished_at' => null,
                'share_token_hash' => null, 'share_expires_at' => null, 'branding' => $this->branding->snapshot($report->project)])->save();
        });
        $this->audit->logSafely('report.regenerated', $report->project, [], ['title' => $report->title], [], $report, $by);
        GenerateReportJob::dispatch($report->id);

        return $report->refresh();
    }

    public function delete(Report $report, User $by): void
    {
        $this->deleteFile($report);
        $this->audit->logSafely('report.deleted', $report->project, ['title' => $report->title], [], [], $report, $by);
        $report->delete();
    }

    /** Creates (or replaces) the share link. @return array{url: string, expires_at: string} the only time the token is visible */
    public function share(Report $report, User $by, int $days): array
    {
        $token = Str::random(48);
        $expires = CarbonImmutable::now()->addDays($days);
        $report->forceFill(['share_token_hash' => self::hash($token), 'share_expires_at' => $expires, 'share_views' => 0])->save();
        $this->audit->logSafely('report.shared', $report->project, [], ['expires_at' => $expires->toIso8601String()], ['days' => $days], $report, $by);

        return ['url' => route('reports.shared', ['token' => $token]), 'expires_at' => $expires->toIso8601String()];
    }

    public function revokeShare(Report $report, User $by): void
    {
        $report->forceFill(['share_token_hash' => null, 'share_expires_at' => null])->save();
        $this->audit->logSafely('report.share_revoked', $report->project, [], [], [], $report, $by);
    }

    /** The ready report behind a share token, or null (unknown, revoked or expired). */
    public function resolveShare(string $token): ?Report
    {
        if (strlen($token) < 20 || strlen($token) > 100) {
            return null;
        }
        $report = Report::query()->with('project')->where('share_token_hash', self::hash($token))->first();
        if ($report === null || ! $report->shareActive() || $report->status !== ReportStatus::Ready || $report->file_path === null) {
            return null;
        }

        return $report;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function deleteFile(Report $report): void
    {
        if ($report->file_path !== null) {
            Storage::disk(self::DISK)->delete($report->file_path);
        }
    }

    public function inFlight(Project $project): int
    {
        return (int) Report::query()->where('project_id', $project->id)->whereIn('status', [ReportStatus::Queued->value, ReportStatus::Generating->value])->count();
    }

    /** @throws ValidationException */
    private function assertCapacity(Project $project): void
    {
        $max = (int) config('seo.reports.max_in_flight', 2);
        if ($this->inFlight($project) >= $max) {
            throw ValidationException::withMessages(['limit' => trans_choice('{1} A report is already being generated. Wait for it to finish.|[2,*] :n reports are already being generated. Wait for one to finish.', $max, ['n' => $max])]);
        }
    }
}
