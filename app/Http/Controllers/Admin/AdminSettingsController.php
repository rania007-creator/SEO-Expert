<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminSettingsController extends Controller
{
    public function __construct(private SettingsRepository $settings) {}

    public function index(): View
    {
        $rows = collect($this->settings->definitions())->map(fn (array $def, string $key) => $def + [
            'key' => $key, 'value' => $this->settings->get($key), 'default' => $this->settings->default($key), 'overridden' => $this->settings->isOverridden($key),
        ])->groupBy('group');

        // Secrets (API keys, passwords) are .env-only and are not sent to this page at all.
        return view('admin.settings', ['groups' => $rows]);
    }

    /** Saves every setting of one group together: nothing is stored unless all values are valid. */
    public function updateGroup(Request $request): RedirectResponse
    {
        $group = (string) $request->input('group');
        $defs = collect($this->settings->definitions())->filter(fn (array $d) => ($d['group'] ?? null) === $group);
        abort_if($defs->isEmpty(), 404);
        $values = (array) $request->input('values', []);
        // A setting that is not in the request is left as it is.
        $defs = $defs->filter(fn (array $d, string $key) => array_key_exists($key, $values));

        $errors = [];
        foreach ($defs as $key => $def) {
            try {
                $this->settings->validate($key, $def, $values[$key]);
            } catch (ValidationException $e) {
                $errors[$key] = $e->errors()[$key][0] ?? $e->errors()['value'][0] ?? 'Invalid value.';
            }
        }
        if ($errors) {
            return back()->withInput()->with('group_errors', $errors)->with('open_group', $group);
        }
        foreach ($defs as $key => $def) {
            $this->settings->set($key, $values[$key], $request->user());
        }

        return back()->with('success', $group.' settings saved. They apply to new jobs and requests.');
    }

    public function resetGroup(Request $request): RedirectResponse
    {
        $group = (string) $request->input('group');
        $defs = collect($this->settings->definitions())->filter(fn (array $d) => ($d['group'] ?? null) === $group);
        abort_if($defs->isEmpty(), 404);
        foreach ($defs as $key => $def) {
            if ($this->settings->isOverridden($key)) {
                $this->settings->reset($key, $request->user());
            }
        }

        return back()->with('success', $group.' settings were reset to their defaults.');
    }

    /** Saves ONE setting per request so a rejected value never blocks an unrelated one. */
    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless($this->settings->definition($key) !== null, 404);

        try {
            $this->settings->set($key, $request->input('value'), $request->user());
        } catch (ValidationException $e) {
            $messages = $e->errors()[$key] ?? $e->errors()['value'] ?? ['Invalid value.'];

            return back()->withInput(['values' => [$key => $request->input('value')]])
                ->withErrors(['value' => $messages], 'setting_'.str_replace('.', '_', $key))
                ->with('group_errors', [$key => $messages[0]])->with('open_group', $this->settings->definition($key)['group'] ?? null);
        }

        return back()->with('success', 'Setting saved. It applies to new jobs and requests.');
    }

    public function reset(Request $request, string $key): RedirectResponse
    {
        abort_unless($this->settings->definition($key) !== null, 404);
        $this->settings->reset($key, $request->user());

        return back()->with('success', 'Setting reset to its default.');
    }
}
