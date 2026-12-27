<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\UpdateReportBrandingRequest;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\ReportBranding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Report branding (guide M12.7): text and the logo. Saving needs `manage`; the logo is served to members (`view`) through this controller only. */
class ReportBrandingController extends Controller
{
    public function __construct(private ReportBranding $branding, private AuditLogger $audit) {}

    public function update(UpdateReportBrandingRequest $request, Project $project): JsonResponse
    {
        $old = $this->branding->get($project);
        $this->branding->save($project, $request->validated());
        $this->audit->logSafely('report.branding_updated', $project, array_intersect_key($old, array_flip(['title', 'subtitle', 'accent', 'prepared_by', 'client'])), $request->validated(), [], null, $request->user());

        return response()->json(['branding' => $this->branding->get($project), 'message' => __('Branding saved. New reports use it.')]);
    }

    public function storeLogo(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        $request->validate(['logo' => ['required', 'file']]);
        $this->branding->storeLogo($project, $request->file('logo'));
        $this->audit->logSafely('report.logo_uploaded', $project, [], [], [], null, $request->user());

        return response()->json(['logo_url' => route('reports.branding.logo', $project).'?v='.time(), 'message' => __('Logo uploaded.')]);
    }

    public function logo(Project $project): StreamedResponse
    {
        $this->authorize('view', $project);
        $b = $this->branding->get($project);
        abort_unless($b['has_logo'], 404);

        return Storage::disk(ReportBranding::DISK)->response((string) $b['logo_path'], 'logo.png', [
            'Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300', 'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function destroyLogo(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->branding->removeLogo($project);
        $this->audit->logSafely('report.logo_removed', $project, [], [], [], null, $request->user());

        return response()->json(['message' => __('Logo removed.')]);
    }
}
