<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\PlatformAlertType;
use App\Http\Controllers\Controller;
use App\Models\PlatformAlert;
use App\Services\Admin\PlatformAlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAlertController extends Controller
{
    public function __construct(private PlatformAlertService $alerts) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $status = in_array($request->query('status'), ['open', 'acknowledged', 'resolved'], true) ? (string) $request->query('status') : '';
        $type = in_array($request->query('type'), array_column(PlatformAlertType::cases(), 'value'), true) ? (string) $request->query('type') : '';

        return view('admin.alerts', [
            'alerts' => PlatformAlert::query()->whereIn('type', $this->alerts->visibleTypes($user))
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->when($type !== '', fn ($q) => $q->where('type', $type))
                ->orderByDesc('last_triggered_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'type' => $type,
            'types' => array_values(array_filter(PlatformAlertType::cases(), fn ($t) => in_array($t->value, $this->alerts->visibleTypes($user), true))),
            'service' => $this->alerts,
        ]);
    }

    /** Where each alert type reaches the signed-in Super Admin (own page, separate from the alert list). */
    public function settings(Request $request): View
    {
        return view('admin.alert-settings', ['types' => PlatformAlertType::cases(), 'service' => $this->alerts]);
    }

    public function acknowledge(Request $request, PlatformAlert $alert): RedirectResponse
    {
        $this->alerts->acknowledge($alert, $request->user());

        return back()->with('success', 'Alert acknowledged.');
    }

    public function resolve(Request $request, PlatformAlert $alert): RedirectResponse
    {
        $this->alerts->resolve($alert, $request->user());

        return back()->with('success', 'Alert resolved.');
    }

    public function preferences(Request $request): RedirectResponse
    {
        $data = $request->validate(['prefs' => ['nullable', 'array'], 'prefs.*' => ['array'], 'prefs.*.email' => ['nullable', 'boolean'], 'prefs.*.in_app' => ['nullable', 'boolean']]);
        $this->alerts->savePreferences($request->user(), $data['prefs'] ?? []);

        return back()->with('success', 'Alert preferences saved.');
    }
}
