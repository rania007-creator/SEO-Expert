<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\View\View;

/**
 * Module 12 static frontend preview: renders the Reports screens with SAMPLE data (resources/views/reports/mock.php).
 * It reads nothing from the database, generates, stores, shares, schedules or exports nothing. Replace it with the real controller when the Module 12 backend is built.
 */
class ReportsPreviewController extends Controller
{
    public function __invoke(Project $project): View
    {
        $this->authorize('view', $project);

        return view('reports.index', ['project' => $project]);
    }
}
