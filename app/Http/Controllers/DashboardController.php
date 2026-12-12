<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\SetCurrentProject;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The main (user-level) dashboard: one overview of the whole workspace, not of a single project.
 * A Super Admin manages the platform instead and goes to the administration overview.
 *
 * View-only: it lists the projects the user may see (the same Project::visibleTo query as the project list, so inaccessible projects never appear)
 * and hands them to the view. Every SEO figure on the page is labelled sample data (resources/views/dashboard/mock.php); nothing is calculated here.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->is_super_admin) {
            return redirect()->route('admin.home');
        }

        // The dashboard is not a project page: like the project list, it clears the "current project" so the sidebar and switcher read "All projects".
        $request->session()->forget(SetCurrentProject::SESSION_KEY);

        $projects = Project::query()
            ->visibleTo($user)
            ->with(['memberships' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderBy('name')
            ->get();

        return view('dashboard', ['projects' => $projects]);
    }
}
