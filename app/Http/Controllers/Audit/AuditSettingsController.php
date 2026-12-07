<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Per-project override of a small whitelist of audit thresholds (guide M3.9). Owner and SEO manager only. */
class AuditSettingsController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function edit(Project $project): View
    {
        $this->authorize('manage', $project);

        return view('audit.settings', [
            'project' => $project,
            'fields' => (array) config('seo.rules.overridable'),
            'defaults' => (array) config('seo.rules.thresholds'),
            'overrides' => $project->auditThresholds(),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);

        $fields = (array) config('seo.rules.overridable');
        $defaults = (array) config('seo.rules.thresholds');
        $rules = [];
        $messages = [];
        foreach ($fields as $key => [$min, $max]) {
            // The number of digits and the numeric range are separate rules: "10 to 100" allows at most 3 digits.
            $digits = strlen((string) $max);
            $rules[$key] = ['bail', 'nullable', 'regex:/^[0-9]+$/', 'integer', 'max_digits:'.$digits, 'min:'.$min, 'max:'.$max];
            $messages["$key.regex"] = 'Use whole numbers only: digits without spaces, commas, decimals or letters.';
            $messages["$key.max_digits"] = "Use at most $digits digits.";
            $messages["$key.min"] = $messages["$key.max"] = "Enter a value between $min and $max.";
            $messages["$key.integer"] = $messages["$key.regex"];
        }
        $data = $request->validate($rules, $messages);

        // Blank = back to the default; only values that differ from the default are stored.
        $new = [];
        foreach ($fields as $key => $_) {
            if (($data[$key] ?? null) !== null && (int) $data[$key] !== (int) $defaults[$key]) {
                $new[$key] = (int) $data[$key];
            }
        }

        $effective = fn (string $key) => $new[$key] ?? (int) $defaults[$key];
        $pairs = [['title_min', 'title_max'], ['meta_min', 'meta_max']];
        $errors = [];
        foreach ($pairs as [$low, $high]) {
            if ($effective($low) >= $effective($high)) {
                $errors[$low] = ucfirst(strtolower($fields[$low][2])).' must be smaller than the '.strtolower($fields[$high][2]).'.';
            }
        }
        if ($errors !== []) {
            return back()->withErrors($errors)->withInput();
        }

        $old = $project->auditThresholds();
        if ($old == $new) {
            return back()->with('success', 'Nothing changed.');
        }

        $settings = (array) $project->settings;
        if ($new === []) {
            unset($settings['audit_thresholds']);
        } else {
            $settings['audit_thresholds'] = $new;
        }
        $project->settings = $settings === [] ? null : $settings;
        $project->save();

        $this->audit->log('audit.settings_updated', $project, $old, $new);

        return redirect()->route('audit.settings', $project)->with('success', 'Audit settings saved. Run the audit again to apply them to an existing crawl.');
    }
}
