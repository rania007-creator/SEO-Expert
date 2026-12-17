<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Google\GoogleApiException;
use App\Services\Google\GoogleIntegrationService;
use App\Services\Google\GoogleOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Module 5: connect / reconnect (owner), property choice (owner), sync now (owner + SEO manager), disconnect (owner).
 * Policies are enforced here as well as in the UI: hiding a button is never the protection.
 */
class GoogleConnectionController extends Controller
{
    public function __construct(private GoogleOAuthService $oauth, private GoogleIntegrationService $integrations) {}

    /** Starts the OAuth flow. POST on purpose: it must carry the CSRF token, a link on another site cannot start it. */
    public function connect(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);
        if (! $this->oauth->isConfigured()) {
            return redirect()->route('google.index', $project)->with('error', __('Google sign-in is not set up on this server yet. The administrator must add the Google client ID and secret (see docs/INTEGRATIONS.md).'));
        }

        return redirect()->away($this->oauth->authorizationUrl($request->user(), $project));
    }

    /** Google sends the owner back here (a fixed URL registered in Google Cloud, so it is not project scoped). */
    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $projectId = $state === '' ? null : $this->oauth->consumeState($state, $request->user());
        $project = $projectId ? Project::query()->visibleTo($request->user())->find($projectId) : null;

        // Unknown, expired, reused or foreign state: nothing is stored.
        if ($project === null || ! $request->user()->can('administer', $project)) {
            return redirect()->route('google.overview')->with('error', __('The Google sign-in link was invalid or expired. Start the connection again.'));
        }
        $back = redirect()->route('google.index', $project);

        if ($request->query('error') !== null || (string) $request->query('code', '') === '') {
            return $back->with('error', __('Google access was not granted, so nothing was connected.'));
        }
        if (! $project->isVerified()) {
            return $back->with('error', __('Verify the website before connecting Google.'));
        }

        try {
            $tokens = $this->oauth->exchangeCode((string) $request->query('code'));
            $this->integrations->connect($project, $request->user(), $tokens);
        } catch (GoogleApiException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('success', __('Google connected with read-only access. Choose the properties to import.'));
    }

    public function refreshProperties(Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);
        $integration = $this->integrations->find($project);
        abort_if($integration === null || ! $integration->isActive(), 404);

        try {
            $this->integrations->refreshProperties($integration);
        } catch (GoogleApiException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('The property list was refreshed.'));
    }

    public function saveProperties(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);
        $integration = $this->integrations->find($project);
        abort_if($integration === null || ! $integration->isActive(), 404);

        $data = $request->validate([
            'gsc_property' => ['required', 'string', 'max:500'],
            'ga_property' => ['nullable', 'string', 'max:100'],
            'analytics_disabled' => ['nullable', 'boolean'],
        ]);
        $analyticsOff = (bool) ($data['analytics_disabled'] ?? false);
        $newGa = $analyticsOff ? '' : ($data['ga_property'] ?? '');
        $changed = $integration->property_identifier !== $data['gsc_property'] || ($integration->gaProperty()['id'] ?? '') !== $newGa;
        $this->integrations->saveProperties($integration, $request->user(), $data['gsc_property'], $data['ga_property'] ?? null, $analyticsOff);

        // The first choice (or a changed choice) starts the import of the last 90 days.
        $started = $changed && $this->integrations->requestSync($integration->refresh(), $request->user(), 'backfill') !== null;

        return redirect()->route('google.index', $project)->with('success', $started ? __('Properties saved. The first import started; reports appear when it finishes.') : __('Properties saved.'));
    }

    public function sync(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $integration = $this->integrations->find($project);
        if ($integration === null || ! $integration->isActive() || empty($integration->property_identifier)) {
            return back()->with('error', __('Connect Google and choose a property before syncing.'));
        }

        $run = $this->integrations->requestSync($integration, $request->user());

        return $run === null
            ? back()->with('error', __('A sync is already running. Wait for it to finish.'))
            : back()->with('success', __('Sync started. It runs in the background.'));
    }

    public function disconnect(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('administer', $project);
        $data = $request->validate(['keep_data' => ['required', 'in:keep,delete']]);
        $integration = $this->integrations->find($project);
        abort_if($integration === null, 404);

        $this->integrations->disconnect($integration, $request->user(), $data['keep_data'] === 'delete');

        return redirect()->route('google.index', $project)->with('success', $data['keep_data'] === 'delete'
            ? __('Google was disconnected and the imported data was deleted.')
            : __('Google was disconnected. The imported data was kept.'));
    }
}
