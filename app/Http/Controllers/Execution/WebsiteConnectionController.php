<?php

declare(strict_types=1);

namespace App\Http\Controllers\Execution;

use App\Enums\ActionType;
use App\Enums\IntegrationProvider;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentProject;
use App\Models\Project;
use App\Services\Execution\Support\SiteHttp;
use App\Services\Execution\WebsiteConnections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Module 10: the project's website connection. Every member sees the status; only the owner connects, tests or disconnects. */
class WebsiteConnectionController extends Controller
{
    public function __construct(private WebsiteConnections $connections) {}

    /** Sidebar entry: the current (or only) project's page, otherwise a project picker (same rules as the other module entries). */
    public function overview(Request $request): View|RedirectResponse
    {
        $projects = Project::query()->visibleTo($request->user())->orderBy('name')->get(['projects.id', 'projects.name', 'projects.domain']);
        $target = $projects->firstWhere('id', $request->session()->get(SetCurrentProject::SESSION_KEY)) ?? ($projects->count() === 1 ? $projects->first() : null);
        if ($target) {
            return redirect()->route('website.index', $target);
        }

        return view('projects.module-entry', ['projects' => $projects, 'route' => 'website.index', 'title' => __('Website'), 'icon' => 'globe']);
    }

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);
        $integration = $this->connections->find($project);
        $types = [];
        if ($integration !== null) {
            $adapter = $this->connections->adapter($integration);
            foreach (ActionType::cases() as $type) {
                $types[] = ['label' => $type->label(), 'reason' => $adapter->unsupportedReason($type)];
            }
        }

        return view('website.index', [
            'project' => $project, 'integration' => $integration, 'types' => $types,
            'canAdminister' => $request->user()->can('administer', $project), 'result' => session('website_result'),
        ]);
    }

    public function connect(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);
        $data = $request->validate([
            'provider' => ['required', Rule::in([IntegrationProvider::Wordpress->value, IntegrationProvider::CustomApi->value])],
            'address' => ['required', 'string', 'url', 'max:255'],
            'username' => ['nullable', 'required_if:provider,wordpress', 'string', 'max:60'],
            'password' => ['nullable', 'required_if:provider,wordpress', 'string', 'max:200'],
            'token' => ['nullable', 'required_if:provider,custom_api', 'string', 'min:'.(int) config('website_execution.custom_api_min_token_length', 32), 'max:500'],
            'secret' => ['nullable', 'string', 'min:32', 'max:500'],
        ]);
        if (! SiteHttp::allowedAddress($data['address'], $project->domain)) {
            throw ValidationException::withMessages(['address' => __('Use an https address on :d (or www.:d).', ['d' => $project->domain])]);
        }
        $credentials = $data['provider'] === IntegrationProvider::Wordpress->value
            ? ['username' => trim((string) $data['username']), 'password' => (string) $data['password']]
            : array_filter(['token' => (string) $data['token'], 'secret' => (string) ($data['secret'] ?? '')], fn ($v) => $v !== '');

        $result = $this->connections->connect($project, $request->user(), $data['provider'], $data['address'], $credentials);
        $flash = ['ok' => $result->ok, 'message' => $result->message, 'hints' => $result->hints];
        if (! $result->ok) {
            return back()->withInput($request->only('provider', 'address', 'username'))->with('website_result', $flash);
        }

        return redirect()->route('website.index', $project)->with('website_result', $flash)->with('success', __('The website is connected.'));
    }

    public function test(Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);
        $integration = $this->connections->find($project) ?? abort(404);
        $result = $this->connections->test($integration);

        return redirect()->route('website.index', $project)->with('website_result', ['ok' => $result->ok, 'message' => $result->message, 'hints' => $result->hints]);
    }

    public function disconnect(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);
        $integration = $this->connections->find($project) ?? abort(404);
        $this->connections->disconnect($integration, $request->user());

        return redirect()->route('website.index', $project)->with('success', __('The website was disconnected. Its login details were deleted.'));
    }
}
