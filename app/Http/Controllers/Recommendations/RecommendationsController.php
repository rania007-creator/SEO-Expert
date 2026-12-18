<?php

declare(strict_types=1);

namespace App\Http\Controllers\Recommendations;

use App\Events\InternalLinkAccepted;
use App\Http\Controllers\Controller;
use App\Jobs\Ai\GenerateRecommendationsJob;
use App\Models\ContentSuggestion;
use App\Models\InternalLinkSuggestion;
use App\Models\KeywordIntentLabel;
use App\Models\Project;
use App\Models\Recommendation;
use App\Services\Ai\AiExplorer;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiRun;
use App\Services\Ai\ContentAssistant;
use App\Services\Ai\IntentLabeler;
use App\Services\Audit\AuditLogger;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 8: AI recommendations, content assistant, internal linking and search intent. Read: every member. Generate, regenerate, decide on
 * recommendations, link ideas and intent labels: owner and SEO manager (policy `manage`). Write a brief: editor and above (policy `edit`).
 * Everything the model produces is a suggestion; nothing here reaches the execution layer. Rows are always looked up inside the project, so
 * another project's id is a 404. Mutations answer with the full fresh page data.
 */
class RecommendationsController extends Controller
{
    public function __construct(private AiExplorer $explorer, private AiGateway $gateway, private ContentAssistant $assistant, private IntentLabeler $intents, private AuditLogger $audit) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('recommendations.index', ['project' => $project, 'ai' => $this->explorer->page($project, $request->user())]);
    }

    public function data(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json($this->explorer->page($project, $request->user()));
    }

    /** Starts the background run (recommendations, link ideas, intent labels). */
    public function generate(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        abort_if(AiRun::active($project->id), 409, __('A run is already in progress. It will finish shortly.'));
        AiRun::set($project->id, 'queued', __('Waiting for a worker…'));
        $this->audit->logSafely('ai.recommendations_requested', $project, [], [], [], null, $request->user());
        GenerateRecommendationsJob::dispatch($project->id, $request->user()->id);

        return response()->json($this->explorer->page($project, $request->user()), 202);
    }

    public function regenerate(Request $request, Project $project, int $recommendation): JsonResponse
    {
        $this->authorize('manage', $project);
        $rec = Recommendation::query()->where('project_id', $project->id)->findOrFail($recommendation);
        abort_if(AiRun::active($project->id), 409, __('A run is already in progress. It will finish shortly.'));
        AiRun::set($project->id, 'queued', __('Waiting for a worker…'));
        GenerateRecommendationsJob::dispatch($project->id, $request->user()->id, $rec->subject_hash, true);

        return response()->json($this->explorer->page($project, $request->user()), 202);
    }

    public function update(Request $request, Project $project, int $recommendation): JsonResponse
    {
        $this->authorize('manage', $project);
        $rec = Recommendation::query()->where('project_id', $project->id)->findOrFail($recommendation);
        $data = $request->validate(['status' => ['required', Rule::in(Recommendation::STATUSES)]]);
        $old = $rec->status;
        $rec->update($data);
        $this->audit->logSafely('recommendation.status_changed', $project, ['status' => $old], ['status' => $rec->status], [], $rec, $request->user());

        return response()->json($this->explorer->page($project, $request->user()));
    }

    /** Builds a content brief now (one model call, or the rule-based template when AI is unavailable). */
    public function content(Request $request, Project $project): JsonResponse
    {
        $this->authorize('edit', $project);
        $data = $request->validate([
            'keyword' => ['required', 'string', 'min:3', 'max:80'],
            'url' => ['nullable', 'string', 'max:300', 'regex:~^(/[^\s]*|https?://[^\s]+)$~i'],
            'type' => ['required', Rule::in(ContentSuggestion::TYPES)], 'tone' => ['required', Rule::in(ContentSuggestion::TONES)], 'length' => ['required', Rule::in(ContentSuggestion::LENGTHS)],
        ], ['keyword.required' => __('Enter the keyword or topic the content is about.'), 'keyword.min' => __('Use at least 3 characters.'), 'keyword.max' => __('Use at most 80 characters.'),
            'url.regex' => __('Enter a path such as /guides/trail-shoes or a full web address.')]);
        $brief = $this->assistant->generate($project, $request->user()->id, $data);
        $this->audit->logSafely('ai.content_generated', $project, [], ['keyword' => $data['keyword'], 'type' => $data['type'], 'source' => $brief['source']], [], null, $request->user());

        return response()->json(['brief' => $brief, 'used' => $this->gateway->usedToday($project), 'history' => $this->explorer->page($project, $request->user())['history']], 201);
    }

    public function updateContent(Request $request, Project $project, int $suggestion): JsonResponse
    {
        $this->authorize('edit', $project);
        $row = ContentSuggestion::query()->where('project_id', $project->id)->findOrFail($suggestion);
        $row->update($request->validate(['status' => ['required', Rule::in(['draft', 'accepted', 'discarded'])]]));

        return response()->json(['id' => $row->id, 'status' => $row->status, 'history' => $this->explorer->page($project, $request->user())['history']]);
    }

    public function updateLink(Request $request, Project $project, int $link): JsonResponse
    {
        $this->authorize('manage', $project);
        $row = InternalLinkSuggestion::query()->where('project_id', $project->id)->findOrFail($link);
        $row->update($request->validate(['status' => ['required', Rule::in(InternalLinkSuggestion::STATUSES)]]));
        if ($row->status === 'accepted') {
            InternalLinkAccepted::dispatch($row, $request->user());   // the Action Center listens and creates the action
        }

        return response()->json($this->explorer->page($project, $request->user()));
    }

    public function updateIntent(Request $request, Project $project, int $label): JsonResponse
    {
        $this->authorize('manage', $project);
        $row = KeywordIntentLabel::query()->where('project_id', $project->id)->findOrFail($label);
        $data = $request->validate(['intent' => ['nullable', Rule::in(['informational', 'commercial', 'transactional', 'navigational', 'local'])]]);
        $this->intents->choose($row, $data['intent'] ?? null);

        return response()->json($this->explorer->page($project, $request->user()));
    }

    /** CSV of the recommendations with the same filters the table uses. */
    public function export(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('view', $project);
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:200'], 'category' => ['nullable', Rule::in(Recommendation::CATEGORIES)], 'priority' => ['nullable', 'in:high,medium,low'],
            'source' => ['nullable', Rule::in(Recommendation::SOURCES)], 'status' => ['nullable', Rule::in(['active', 'all', ...Recommendation::STATUSES])],
        ]);
        $status = $f['status'] ?? 'active';
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $rows = Recommendation::query()->where('project_id', $project->id)->orderByDesc('score')->orderBy('id')->get()->filter(function (Recommendation $r) use ($f, $status, $q) {
            return ($status === 'all' || ($status === 'active' ? in_array($r->status, ['new', 'accepted'], true) : $r->status === $status))
                && (empty($f['category']) || $r->category === $f['category']) && (empty($f['priority']) || $r->priority === $f['priority']) && (empty($f['source']) || $r->source === $f['source'])
                && ($q === '' || str_contains(mb_strtolower($r->title.' '.$r->url), $q));
        });

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            Csv::bom($out);
            Csv::row($out, ['Title', 'Category', 'Priority', 'Impact', 'Effort', 'Confidence', 'Status', 'Source', 'Written by', 'Page', 'Problem', 'Why it matters', 'Steps', 'Evidence', 'Created']);
            foreach ($rows as $r) {
                Csv::row($out, [Csv::cell($r->title), Csv::cell($r->category), Csv::cell($r->priority), Csv::cell($r->impact), Csv::cell($r->effort), Csv::cell($r->confidence.'%', 'number'), Csv::cell($r->status), Csv::cell($r->source),
                    Csv::cell($r->origin === 'ai' ? 'AI suggestion' : 'Rule-based'), Csv::cell($r->url), Csv::cell($r->problem), Csv::cell($r->why), Csv::cell(implode(' | ', (array) $r->steps)), Csv::cell(implode(' | ', (array) $r->evidence)), Csv::cell($r->created_at?->toDateString())]);
            }
            fclose($out);
        }, 'recommendations-'.now('UTC')->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
