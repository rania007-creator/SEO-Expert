<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A shared report (guide M12.6): public on purpose, the unguessable token is the credential. View-only (streams the PDF inline), rate limited,
 * and 404 for an unknown, expired or revoked token, so a wrong token reveals nothing.
 */
class SharedReportController extends Controller
{
    public function __invoke(string $token, ReportService $reports): StreamedResponse
    {
        $report = $reports->resolveShare($token);
        abort_if($report === null || ! Storage::disk(ReportService::DISK)->exists((string) $report->file_path), 404);
        $report->increment('share_views');

        return Storage::disk(ReportService::DISK)->response((string) $report->file_path, $report->filename(), [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$report->filename().'"',
            'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
