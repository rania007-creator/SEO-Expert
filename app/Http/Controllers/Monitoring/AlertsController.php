<?php

declare(strict_types=1);

namespace App\Http\Controllers\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Project;
use App\Services\Access\ProjectAccess;
use App\Services\Monitoring\AlertPreferences;
use App\Services\Monitoring\AlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Module 11 (M11.9): the Alerts center. Every member sees the project's alerts; the owner and SEO managers acknowledge and resolve them
 * (`manage`); every member sets their own notification preferences for the project.
 */
class AlertsController extends Controller
{
    public function __construct(private AlertService $alerts, private AlertPreferences $preferences) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);
        $status = in_array($request->query('status'), ['active', 'open', 'acknowledged', 'resolved', 'all'], true) ? (string) $request->query('status') : 'active';
        $severity = AlertSeverity::tryFrom((string) $request->query('severity'));
        $type = AlertType::tryFrom((string) $request->query('type'));
        $open = ctype_digit((string) $request->query('open')) ? (int) $request->query('open') : null;

        $alerts = Alert::query()->where('project_id', $project->id)
            ->when($status === 'active', fn ($q) => $q->where('status', '!=', 'resolved'))
            ->when(in_array($status, ['open', 'acknowledged', 'resolved'], true), fn ($q) => $q->where('status', $status))
            ->when($severity, fn ($q) => $q->where('severity', $severity->value))
            ->when($type, fn ($q) => $q->where('type', $type->value))
            ->orderByRaw("FIELD(status, 'open', 'acknowledged', 'resolved')")->orderByRaw("FIELD(severity, 'critical', 'warning', 'info')")->orderByDesc('last_triggered_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();
        $counts = Alert::query()->where('project_id', $project->id)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        return view('monitoring.alerts', [
            'project' => $project, 'alerts' => $alerts, 'counts' => $counts, 'open' => $open,
            'filters' => ['status' => $status, 'severity' => $severity?->value, 'type' => $type?->value],
            'canManage' => $request->user()->can('manage', $project),
        ]);
    }

    public function acknowledge(Request $request, Project $project, int $alert): RedirectResponse
    {
        $this->authorize('manage', $project);
        $this->alerts->acknowledge($this->find($project, $alert), $request->user());

        return back()->with('status', __('Alert acknowledged.'));
    }

    public function resolve(Request $request, Project $project, int $alert): RedirectResponse
    {
        $this->authorize('manage', $project);
        $this->alerts->resolve($this->find($project, $alert), $request->user());

        return back()->with('status', __('Alert resolved. It opens again if the problem comes back.'));
    }

    public function preferences(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('monitoring.preferences', ['project' => $project,
            'prefs' => $this->preferences->page($request->user(), $project, app(ProjectAccess::class)->role($request->user(), $project))]);
    }

    public function savePreferences(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('view', $project);
        $data = $request->validate(['in_app' => ['array'], 'in_app.*' => ['in:1'], 'email' => ['array'], 'email.*' => ['in:1'], 'digest' => ['sometimes', 'boolean']]);
        $types = [];
        foreach (AlertType::values() as $t) {
            $types[$t] = ['in_app' => isset($data['in_app'][$t]), 'email' => isset($data['email'][$t])];
        }
        $this->preferences->save($request->user(), $project, $types, (bool) ($data['digest'] ?? false));

        return redirect()->route('alerts.preferences', $project)->with('status', __('Notification settings saved.'));
    }

    private function find(Project $project, int $id): Alert
    {
        return Alert::query()->where('project_id', $project->id)->findOrFail($id);
    }
}
