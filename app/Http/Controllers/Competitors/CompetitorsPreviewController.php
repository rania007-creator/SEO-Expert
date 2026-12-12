<?php

declare(strict_types=1);

namespace App\Http\Controllers\Competitors;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\View\View;

/**
 * Module 7 static frontend preview: renders the Competitors and Content Gaps screens with SAMPLE data
 * (resources/views/competitors/mock.php). It reads nothing from the database. Replace it with the real controller when the Module 7 backend is built.
 */
class CompetitorsPreviewController extends Controller
{
    public function __invoke(Project $project): View
    {
        $this->authorize('view', $project);

        return view('competitors.index', ['project' => $project]);
    }
}
