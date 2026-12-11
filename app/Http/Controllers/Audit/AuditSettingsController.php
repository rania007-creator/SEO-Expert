<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Content\Keywords;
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
            'keywords' => Keywords::projectKeywords($project->settings),
            'maxKeywords' => (int) config('seo.onpage.max_keywords'),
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

    /** The target keywords of the website, one per line (guide M4.1). They apply to pages whose address contains the keyword. */
    public function keywords(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);

        $max = (int) config('seo.onpage.max_keywords');
        $data = $request->validate(['keywords' => ['nullable', 'string', 'max:10000', 'regex:/^[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F<>]*$/u']], [
            'keywords.regex' => 'Keywords cannot contain control characters or the characters < and >.',
            'keywords.max' => 'The list is too long.',
        ]);

        $list = [];
        foreach (preg_split('/\R/u', (string) ($data['keywords'] ?? '')) ?: [] as $line) {
            $keyword = Keywords::clean($line);
            if ($keyword !== null) {
                if (mb_strlen(trim((string) preg_replace('/\s+/u', ' ', $line))) > 120) {
                    return back()->withErrors(['keywords' => 'Each keyword can have at most 120 characters.'])->withInput();
                }
                $list[] = $keyword;
            }
        }
        $list = array_values(array_unique($list));
        if (count($list) > $max) {
            return back()->withErrors(['keywords' => "Use at most $max keywords."])->withInput();
        }

        $old = Keywords::projectKeywords($project->settings);
        if ($old === $list) {
            return back()->with('success', 'Nothing changed.');
        }

        $settings = (array) $project->settings;
        if ($list === []) {
            unset($settings['target_keywords']);
        } else {
            $settings['target_keywords'] = $list;
        }
        $project->settings = $settings === [] ? null : $settings;
        $project->save();

        $this->audit->log('audit.keywords_updated', $project, ['keywords' => $old], ['keywords' => $list]);

        return redirect()->route('audit.settings', $project)->with('success', 'Target keywords saved. Run the audit again to apply them to an existing crawl.');
    }
}
