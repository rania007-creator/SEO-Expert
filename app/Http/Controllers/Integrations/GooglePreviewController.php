<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\View\View;

/**
 * Module 5 static frontend preview: renders the Google Data screens with SAMPLE data (resources/views/integrations/google/mock.php).
 * It reads nothing from the database. Replace it with the real controller when the Module 5 backend is built.
 */
class GooglePreviewController extends Controller
{
    public function __invoke(Project $project): View
    {
        $this->authorize('view', $project);

        return view('integrations.google.index', ['project' => $project]);
    }
}
