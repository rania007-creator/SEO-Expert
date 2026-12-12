<?php

declare(strict_types=1);

namespace App\Http\Controllers\Actions;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\View\View;

/**
 * Module 9 static frontend preview: renders the SEO Action Center screens with SAMPLE data (resources/views/actions/mock.php).
 * It reads nothing from the database, approves, schedules or executes nothing. Replace it with the real controller when the Module 9 backend is built.
 */
class ActionCenterPreviewController extends Controller
{
    public function __invoke(Project $project): View
    {
        $this->authorize('view', $project);

        return view('actions.index', ['project' => $project]);
    }
}
