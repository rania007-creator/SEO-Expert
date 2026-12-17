<?php

declare(strict_types=1);

namespace App\Http\Controllers\Competitors;

use App\Http\Controllers\Controller;
use App\Jobs\Competitors\CompetitorCrawlJob;
use App\Models\Competitor;
use App\Models\CompetitorSuggestion;
use App\Models\ContentGap;
use App\Models\KeywordGap;
use App\Models\Project;
use App\Services\Competitors\CompetitorExplorer;
use App\Services\Competitors\CompetitorManager;
use App\Services\Competitors\GapAnalysisService;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 7: Competitors and Content Gaps. Read (page, JSON, export): every member. Add, switch on or off, remove, refresh, accept or dismiss suggestions,
 * and plan / dismiss gaps: owner and SEO manager (policy `manage`). Competitors and gaps are always looked up inside the project, so another
 * project's id is a 404. Every mutation answers with the full fresh page data, so the screen never drifts from the database.
 */
class CompetitorsController extends Controller
{
    public function __construct(private CompetitorExplorer $explorer, private CompetitorManager $manager, private GapAnalysisService $analysis) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('competitors.index', ['project' => $project, 'cp' => $this->explorer->page($project, $request->user())]);
    }

    public function data(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json($this->explorer->page($project, $request->user()));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        $data = $request->validate(['domain' => ['required', 'string', 'max:300'], 'name' => ['nullable', 'string', 'max:60']], ['domain.required' => __('Enter the competitor website, for example competitor.com.')]);

        $competitor = $this->manager->add($project, $request->user(), $data['domain'], $data['name'] ?? null);
        $this->queue($project, [$competitor]);

        return response()->json($this->explorer->page($project, $request->user()), 201);
    }

    public function update(Request $request, Project $project, int $competitor): JsonResponse
    {
        $this->authorize('manage', $project);
        $c = $this->competitor($project, $competitor);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'disabled'])]]);

        $wasActive = $c->isActive();
        $this->manager->setActive($project, $request->user(), $c, $data['status'] === 'active');
        if ($data['status'] === 'active' && ! $wasActive && $c->pages_found === 0 && $c->crawl_status !== 'blocked') {
            $this->queue($project, [$c]);      // never read yet: read it now
        }
        $this->analysis->run($project, useProvider: false);

        return response()->json($this->explorer->page($project, $request->user()));
    }

    public function destroy(Request $request, Project $project, int $competitor): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->manager->remove($project, $request->user(), $this->competitor($project, $competitor));
        $this->analysis->run($project, useProvider: false);

        return response()->json($this->explorer->page($project, $request->user()));
    }

    /** Re-crawls every active competitor that is not busy and was not read within the cooldown (one queued job each). */
    public function refresh(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manage', $project);

        return $this->refreshing($request, $project, Competitor::query()->where('project_id', $project->id)->where('status', 'active')->orderBy('id')->get()->all());
    }

    public function refreshOne(Request $request, Project $project, int $competitor): JsonResponse
    {
        $this->authorize('manage', $project);
        $c = $this->competitor($project, $competitor);
        abort_if(! $c->isActive(), 422, __('Switch the competitor on before refreshing it.'));

        return $this->refreshing($request, $project, [$c]);
    }

    public function acceptSuggestion(Request $request, Project $project, int $suggestion): JsonResponse
    {
        $this->authorize('manage', $project);
        $s = CompetitorSuggestion::query()->where('project_id', $project->id)->where('status', 'pending')->findOrFail($suggestion);
        $competitor = $this->manager->accept($project, $request->user(), $s);
        $this->queue($project, [$competitor]);

        return response()->json($this->explorer->page($project, $request->user()), 201);
    }

    public function dismissSuggestion(Request $request, Project $project, int $suggestion): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->manager->dismiss(CompetitorSuggestion::query()->where('project_id', $project->id)->where('status', 'pending')->findOrFail($suggestion));

        return response()->json($this->explorer->page($project, $request->user()));
    }

    public function updateKeywordGap(Request $request, Project $project, int $gap): JsonResponse
    {
        $this->authorize('manage', $project);
        $g = KeywordGap::query()->where('project_id', $project->id)->findOrFail($gap);
        $g->update($request->validate(['status' => ['required', Rule::in(KeywordGap::STATUSES)]]));

        return response()->json(['id' => $g->id, 'status' => $g->status]);
    }

    public function updateContentGap(Request $request, Project $project, int $gap): JsonResponse
    {
        $this->authorize('manage', $project);
        $g = ContentGap::query()->where('project_id', $project->id)->findOrFail($gap);
        $g->update($request->validate(['status' => ['required', Rule::in(KeywordGap::STATUSES)]]));

        return response()->json(['id' => $g->id, 'status' => $g->status]);
    }

    /** CSV of the keyword gaps or the content gaps with the same filters the tables use. */
    public function export(Request $request, Project $project, string $kind): StreamedResponse
    {
        $this->authorize('view', $project);
        abort_unless(in_array($kind, ['keyword-gaps', 'content-gaps'], true), 404);
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:200'], 'intent' => ['nullable', 'string', 'max:20'], 'prio' => ['nullable', 'in:high,medium,low'], 'comp' => ['nullable', 'integer', 'min:0'],
            'cluster' => ['nullable', 'string', 'max:60'], 'status' => ['nullable', 'in:active,open,planned,dismissed,all'], 'type' => ['nullable', 'string', 'max:20'], 'action' => ['nullable', 'string', 'max:20'],
        ]);
        $page = $this->explorer->page($project, $request->user());
        $names = array_column($page['competitors'], 'name', 'id');
        $active = array_flip(array_column(array_filter($page['competitors'], fn ($c) => $c['status'] === 'active'), 'id'));
        $status = $f['status'] ?? 'active';
        $prio = fn (int $s) => $s >= 70 ? 'high' : ($s >= 45 ? 'medium' : 'low');
        $statusOk = fn (string $s) => $status === 'all' || ($status === 'active' ? $s !== 'dismissed' : $s === $status);
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $comp = (int) ($f['comp'] ?? 0);
        $common = fn (array $g, array $ids) => $ids !== [] && $statusOk($g['status']) && (empty($f['intent']) || $g['intent'] === $f['intent']) && (empty($f['prio']) || $prio($g['score']) === $f['prio'])
            && ($comp === 0 || in_array($comp, $ids, true)) && (empty($f['cluster']) || $g['cluster'] === $f['cluster']);

        $keywordGaps = $kind === 'keyword-gaps';
        $rows = array_values(array_filter($keywordGaps ? $page['keyword_gaps'] : $page['content_gaps'], function (array $g) use ($keywordGaps, $active, $common, $q, $f) {
            $ids = $keywordGaps ? array_values(array_filter(array_column($g['competitors'], 'id'), fn ($id) => isset($active[$id]))) : array_values(array_filter($g['competitors'], fn ($id) => isset($active[$id])));
            if ($keywordGaps) {
                return $common($g, $ids) && ($q === '' || str_contains(mb_strtolower($g['keyword']), $q));
            }

            return $common($g, $ids) && ($q === '' || str_contains(mb_strtolower($g['topic'].' '.$g['title']), $q)) && (empty($f['type']) || $g['content_type'] === $f['type']) && (empty($f['action']) || $g['action'] === $f['action']);
        }));

        return response()->streamDownload(function () use ($rows, $keywordGaps, $names, $page) {
            $out = fopen('php://output', 'w');
            Csv::bom($out);
            if ($keywordGaps) {
                Csv::row($out, ['Keyword', 'Intent', 'Search volume', 'Difficulty', 'Your position', 'Competitors (position)', 'Priority score', 'Status']);
                foreach ($rows as $g) {
                    Csv::row($out, [Csv::cell($g['keyword']), Csv::cell($g['intent']), Csv::cell($g['volume'], 'number'), Csv::cell($g['difficulty'], 'number'), Csv::cell($g['our_position'], 'number'),
                        Csv::cell(implode('; ', array_map(fn ($h) => ($names[$h['id']] ?? '?').' (#'.($h['position'] ?? '?').')', $g['competitors']))), Csv::cell($g['score'], 'number'), Csv::cell($g['status'])]);
                }
            } else {
                Csv::row($out, ['Topic', 'Intent', 'Action', 'Content type', 'Suggested title', 'Suggested address', 'Competitors', 'Related competitor pages', 'Similarity to your closest page', 'Your closest page', 'Subtopics to cover', 'Priority score', 'Status']);
                foreach ($rows as $g) {
                    Csv::row($out, [Csv::cell($g['topic']), Csv::cell($g['intent']), Csv::cell($page['actions'][$g['action']] ?? $g['action']), Csv::cell($page['content_types'][$g['content_type']] ?? $g['content_type']), Csv::cell($g['title']), Csv::cell($g['slug']),
                        Csv::cell(implode('; ', array_map(fn ($id) => $names[$id] ?? '?', $g['competitors']))), Csv::cell($g['related_pages'], 'number'), Csv::cell(round($g['similarity'] * 100).'%', 'number'), Csv::cell($g['our_page']),
                        Csv::cell(implode('; ', $g['missing'])), Csv::cell($g['score'], 'number'), Csv::cell($g['status'])]);
                }
            }
            fclose($out);
        }, ($keywordGaps ? 'keyword-gaps-' : 'content-gaps-').now('UTC')->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** @param list<Competitor> $targets */
    private function refreshing(Request $request, Project $project, array $targets): JsonResponse
    {
        $cooldown = Carbon::now()->subMinutes((int) config('seo.competitors.refresh_cooldown_minutes'));
        $stale = Carbon::now()->subMinutes((int) config('seo.competitors.stale_after_minutes'));
        $eligible = [];
        $busy = false;
        foreach ($targets as $c) {
            if (in_array($c->crawl_status, ['queued', 'running'], true) && $c->updated_at >= $stale) {
                $busy = true;

                continue;
            }
            if ($c->last_crawled_at !== null && $c->last_crawled_at > $cooldown && $c->crawl_status === 'completed') {
                continue;
            }
            $eligible[] = $c;
        }
        if ($eligible === []) {
            abort(422, $busy ? __('A refresh is already running.') : (count($targets) > 0 ? __('Refreshed a moment ago. Try again in a few minutes.') : __('There is no active competitor to refresh.')));
        }
        $this->queue($project, $eligible);

        return response()->json($this->explorer->page($project, $request->user()), 202);
    }

    /** @param list<Competitor> $competitors */
    private function queue(Project $project, array $competitors): void
    {
        foreach ($competitors as $c) {
            $c->forceFill(['crawl_status' => 'queued', 'note' => null])->save();
            CompetitorCrawlJob::dispatch($project->id, $c->id);
        }
    }

    private function competitor(Project $project, int $id): Competitor
    {
        return Competitor::query()->where('project_id', $project->id)->findOrFail($id);
    }
}
