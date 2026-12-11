<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Projects\ProjectController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The dashboard of a normal account is the project list; a Super Admin manages the platform instead and goes to the administration overview. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($request->user()->is_super_admin) {
            return redirect()->route('admin.home');
        }

        return app(ProjectController::class)->index($request);
    }
}
