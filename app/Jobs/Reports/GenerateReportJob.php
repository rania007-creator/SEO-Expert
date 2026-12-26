<?php

declare(strict_types=1);

namespace App\Jobs\Reports;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Notifications\ReportReadyNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\ReportBranding;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportBuildException;
use App\Services\Reports\ReportScheduler;
use App\Support\Queues;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the PDF of one report (guide M12.5, queue `reports`, 2 tries): status queued → generating → ready | failed (with the reason). The file is
 * written to the private disk only after the whole PDF rendered, so a failure never leaves a partial file. A scheduled report e-mails a link to
 * the members of its schedule who opted in.
 */
class GenerateReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout;

    public function __construct(public int $reportId)
    {
        $this->timeout = (int) config('seo.reports.job_timeout', 300);
        $this->onQueue(Queues::REPORTS);
        $this->afterCommit();
    }

    public function backoff(): int
    {
        return 30;
    }

    public function handle(ReportBuilder $builder, ReportBranding $branding, ReportScheduler $scheduler, AuditLogger $audit): void
    {
        $report = Report::query()->with('project')->find($this->reportId);
        if ($report === null || ! $report->inFlight()) {
            return;   // deleted, or finished by an earlier attempt
        }
        $report->forceFill(['status' => ReportStatus::Generating, 'started_at' => now(), 'error' => null])->save();

        $path = null;
        try {
            $data = $builder->build($report);
            $brand = (array) ($report->branding ?? $branding->snapshot($report->project));
            $pdf = Pdf::loadView('reports.pdf', [
                'report' => $report, 'project' => $report->project, 'sections' => $data['sections'], 'brand' => $brand,
                'logo' => $branding->logoDataUri($brand), 'generatedAt' => now(),
            ])->setPaper('a4');
            $bytes = $pdf->output();
            $pages = (int) $pdf->getDomPDF()->getCanvas()->get_page_count();
            $path = 'reports/'.$report->project_id.'/'.$report->id.'-'.Str::random(24).'.pdf';
            Storage::disk('local')->put($path, $bytes);
            $report->forceFill(['status' => ReportStatus::Ready, 'file_path' => $path, 'file_size' => strlen($bytes), 'pages' => $pages, 'finished_at' => now(), 'error' => null])->save();
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            report($e);
            $this->markFailed($report, $e);

            return;
        }

        $audit->logSafely('report.generated', $report->project, [], ['title' => $report->title, 'pages' => $pages, 'size' => strlen($bytes)], [], $report);
        if (is_array($report->schedule)) {
            foreach ($scheduler->recipients($report->project, (array) ($report->schedule['recipients'] ?? [])) as $user) {
                try {
                    $user->notify(new ReportReadyNotification($report));
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }

    /** Queue-level failure (timeout, crash): the report must not stay "generating". */
    public function failed(Throwable $e): void
    {
        $report = Report::query()->find($this->reportId);
        if ($report !== null && $report->inFlight()) {
            $this->markFailed($report, $e);
        }
    }

    private function markFailed(Report $report, Throwable $e): void
    {
        $why = $e instanceof ReportBuildException
            ? __('The ":s" section could not be built. No file was kept. Try again; if it keeps failing, leave that section out.', ['s' => $e->section])
            : __('The report could not be built. No file was kept. Try again in a moment.');
        $report->forceFill(['status' => ReportStatus::Failed, 'error' => $why, 'file_path' => null, 'file_size' => null, 'pages' => null, 'finished_at' => now()])->save();
    }
}
