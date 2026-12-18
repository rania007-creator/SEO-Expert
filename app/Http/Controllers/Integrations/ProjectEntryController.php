<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentProject;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Project-less entry pages of the Google Data, Keywords, Competitors, AI Recommendations, Action Center, Monitoring, SEO Dashboard and Reports sidebar links (same idea as CrawlController::overview).
 * Only projects the user is a member of are ever listed (Project::visibleTo: pending invitations are not memberships).
 * One project, or the current one: redirect to its page. None: an empty state on this page. Several, none selected: a picker.
 * It reads nothing else and changes nothing; access to the project pages is still enforced by their own policies and middleware.
 */
class ProjectEntryController extends Controller
{
    public function google(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'google.index', __('Google Data'), 'chart');
    }

    public function keywords(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'keywords.index', __('Keywords'), 'search');
    }

    public function competitors(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'competitors.index', __('Competitors & Gaps'), 'users');
    }

    public function recommendations(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'recommendations.index', __('AI Recommendations'), 'pencil');
    }

    public function actions(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'actions.index', __('Action Center'), 'check-circle');
    }

    public function seoDashboard(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'seo-dashboard.index', __('SEO Dashboard'), 'home');
    }

    public function reports(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'reports.index', __('Reports'), 'document');
    }

    public function monitoring(Request $request): View|RedirectResponse
    {
        return $this->enter($request, 'monitoring.index', __('Monitoring & Alerts'), 'bell');
    }

    private function enter(Request $request, string $route, string $title, string $icon): View|RedirectResponse
    {
        $projects = Project::query()->visibleTo($request->user())->orderBy('name')->get(['projects.id', 'projects.name', 'projects.domain']);

        $currentId = $request->session()->get(SetCurrentProject::SESSION_KEY);
        $target = $projects->firstWhere('id', $currentId) ?? ($projects->count() === 1 ? $projects->first() : null);
        if ($target) {
            return redirect()->route($route, $target);
        }

        return view('projects.module-entry', ['projects' => $projects, 'route' => $route, 'title' => $title, 'icon' => $icon]);
    }
}
