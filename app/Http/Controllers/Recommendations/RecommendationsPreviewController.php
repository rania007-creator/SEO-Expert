<?php

declare(strict_types=1);

namespace App\Http\Controllers\Recommendations;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\View\View;

/**
 * Module 8 static frontend preview: renders the AI Recommendations and Content Assistant screens with SAMPLE data
 * (resources/views/recommendations/mock.php). It reads nothing from the database and calls no AI provider.
 * Replace it with the real controller when the Module 8 backend is built.
 */
class RecommendationsPreviewController extends Controller
{
    public function __invoke(Project $project): View
    {
        $this->authorize('view', $project);

        return view('recommendations.index', ['project' => $project]);
    }
}
