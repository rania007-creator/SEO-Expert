<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Enums\BusinessType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentProject;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Models\Project;
use App\Services\Access\PlanLimits;
use App\Services\Access\ProjectAccess;
use App\Services\Access\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function __construct(private ProjectService $projects, private ProjectAccess $access) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));

        // "All projects" is a real choice: forget the last opened project so the switcher and sidebar follow it.
        $request->session()->forget(SetCurrentProject::SESSION_KEY);

        $projects = Project::query()
            ->visibleTo($user)
            ->with(['memberships' => fn ($q) => $q->where('user_id', $user->id)])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('domain', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('projects.index', ['projects' => $projects, 'search' => $search]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if ($message = app(PlanLimits::class)->denialMessage($request->user(), 'projects')) {
            return redirect()->route('projects.index')->with('error', $message);
        }
        $this->authorize('create', Project::class);

        return view('projects.create', ['businessTypes' => BusinessType::cases()]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = $this->projects->create($request->user(), $request->validated());

        return redirect()->route('projects.show', $project)->with('success', 'Project created. Next, verify your website.');
    }

    public function show(Project $project): View
    {
        $this->authorize('view', $project);

        return view('projects.show', [
            'project' => $project,
            'role' => $this->access->role(auth()->user(), $project),
        ]);
    }

    public function edit(Project $project): View
    {
        $this->authorize('administer', $project);

        return view('projects.edit', ['project' => $project, 'businessTypes' => BusinessType::cases()]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->projects->update($project, $request->validated());

        return redirect()->route('projects.edit', $project)->with('success', 'Project settings saved.');
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);

        $request->validate(['confirm_name' => ['required', 'string', Rule::in([$project->name])]], [
            'confirm_name.in' => 'Type the exact project name to confirm deletion.',
        ]);

        $this->projects->delete($project);
        $request->session()->forget('current_project_id');

        return redirect()->route('projects.index')->with('success', 'Project deleted.');
    }
}
