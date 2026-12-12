<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\View\View;

/**
 * Module 12 static frontend preview: renders the SEO dashboard with SAMPLE data (resources/views/seo-dashboard/mock.php).
 * It reads nothing from the database and aggregates nothing. Replace it with the real controller when the Module 12 backend is built.
 */
class SeoDashboardPreviewController extends Controller
{
    public function __invoke(Project $project): View
    {
        $this->authorize('view', $project);

        return view('seo-dashboard.index', ['project' => $project]);
    }
}
