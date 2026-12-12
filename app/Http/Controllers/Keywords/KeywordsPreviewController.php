<?php

declare(strict_types=1);

namespace App\Http\Controllers\Keywords;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\View\View;

/**
 * Module 6 static frontend preview: renders the Keywords, Rankings and Opportunities screens with SAMPLE data
 * (resources/views/keywords/mock.php). It reads nothing from the database. Replace it with the real controller when the Module 6 backend is built.
 */
class KeywordsPreviewController extends Controller
{
    public function __invoke(Project $project): View
    {
        $this->authorize('view', $project);

        return view('keywords.index', ['project' => $project]);
    }
}
