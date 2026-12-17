<?php

declare(strict_types=1);

namespace App\Http\Controllers\Keywords;

use App\Enums\SearchIntent;
use App\Http\Controllers\Controller;
use App\Jobs\Keywords\DetectOpportunitiesJob;
use App\Jobs\Keywords\EnrichKeywordsJob;
use App\Models\Keyword;
use App\Models\Project;
use App\Services\Keywords\CsvKeywordParser;
use App\Services\Keywords\KeywordExplorer;
use App\Services\Keywords\KeywordManager;
use App\Services\Keywords\Providers\KeywordProviderException;
use App\Services\Keywords\Providers\KeywordProviderManager;
use App\Support\Csv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 6: Keywords, Rankings and Opportunities. Read (page, JSON, export): every member. Add, import, edit, delete, refresh: owner and SEO manager
 * (policy `manage`). Connecting or removing a keyword-data provider: owner (`administer`), like the Google connection.
 * The keyword route parameter is scope-bound to the project, so another project's keyword id is a 404.
 */
class KeywordsController extends Controller
{
    public const PDF_MAX_ROWS = 1000;

    public function __construct(private KeywordExplorer $explorer, private KeywordManager $manager, private KeywordProviderManager $providers) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        return view('keywords.index', ['project' => $project, 'kw' => $this->explorer->page($project, $request->user())]);
    }

    public function overview(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        $request->validate(['range' => ['nullable', 'in:7,28,90']]);

        return response()->json($this->explorer->overview($project, (int) $request->query('range', 28)));
    }

    public function list(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        $request->validate($this->listRules());

        return response()->json($this->explorer->rows($project, $request->only(['q', 'intent', 'tracked', 'bucket', 'trend', 'tag']), (string) $request->query('sort', 'clicks'), (string) $request->query('dir', 'desc'), (int) $request->query('page', 1), (int) $request->query('per', 10)));
    }

    public function opportunities(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        $request->validate(['type' => ['nullable', 'string', 'max:20'], 'priority' => ['nullable', 'in:high,medium,low'], 'q' => ['nullable', 'string', 'max:200'], 'sort' => ['nullable', 'in:score,gain'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'per' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return response()->json($this->explorer->opportunities($project, $request->only(['type', 'priority', 'q', 'sort']), (int) $request->query('page', 1), (int) $request->query('per', 8)));
    }

    public function show(Project $project, Keyword $keyword): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json($this->explorer->detail($project, $keyword));
    }

    /** Provider suggestions for one keyword; only called when a provider is connected, and cached for a day so opening a keyword does not use the provider's quota again and again. */
    public function related(Project $project, Keyword $keyword): JsonResponse
    {
        $this->authorize('view', $project);
        $provider = $this->providers->forProject($project);
        if ($provider === null) {
            return response()->json(['available' => false, 'items' => [], 'error' => null]);
        }
        try {
            $items = Cache::remember("keywords:related:{$project->id}:{$keyword->id}", now()->addDay(), fn () => $provider->related($keyword->normalized, $this->providers->country($project), 10));
        } catch (KeywordProviderException $e) {
            return response()->json(['available' => true, 'items' => [], 'error' => $e->getMessage()]);
        }

        return response()->json(['available' => true, 'items' => $items, 'error' => null]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        $data = $request->validate([
            'keyword' => ['required', 'string', 'max:300'], 'url' => ['nullable', 'string', 'max:2048', 'regex:#^https?://[^\s]+\.[^\s]+$#i'],
            'tags' => ['nullable', 'array', 'max:'.(int) config('seo.keywords.max_tags')], 'tags.*' => ['string', 'max:30'], 'tracked' => ['nullable', 'boolean'],
        ], ['url.regex' => __('Enter a full address starting with http:// or https://.')]);

        $text = KeywordManager::clean($data['keyword']);
        if ($text === '' || mb_strlen($text) > 255) {
            throw ValidationException::withMessages(['keyword' => $text === '' ? __('Enter a keyword.') : __('A keyword can have at most 255 characters.')]);
        }
        if (Keyword::query()->where('project_id', $project->id)->where('normalized', KeywordManager::normalize($text))->exists()) {
            throw ValidationException::withMessages(['keyword' => __('This keyword already exists for the project.')]);
        }
        if (Keyword::query()->where('project_id', $project->id)->count() >= (int) config('seo.keywords.max_per_project')) {
            throw ValidationException::withMessages(['keyword' => __('The keyword limit of this project is reached.')]);
        }

        $keyword = $this->manager->add($project, ['keyword' => $text, 'url' => $data['url'] ?? null, 'tags' => $data['tags'] ?? [], 'tracked' => $data['tracked'] ?? true]);

        return response()->json($this->explorer->detail($project, $keyword), 201);
    }

    /** Parses (preview) or imports a CSV file / pasted text. `confirm=1` writes; without it only the counts are returned. */
    public function import(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        $request->validate(['file' => ['nullable', 'file', 'mimes:csv,txt', 'max:'.(int) config('seo.keywords.import_max_kb')], 'text' => ['nullable', 'string', 'max:'.((int) config('seo.keywords.import_max_kb') * 1024)], 'confirm' => ['nullable', 'boolean']]);

        $text = $request->hasFile('file') ? (string) file_get_contents($request->file('file')->getRealPath()) : (string) $request->input('text', '');
        try {
            $parsed = CsvKeywordParser::parse($text);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $known = $parsed['rows'] === [] ? [] : Keyword::query()->where('project_id', $project->id)->whereIn('normalized', array_map(fn ($r) => KeywordManager::normalize($r['keyword']), $parsed['rows']))->pluck('normalized')->flip()->all();
        $new = array_values(array_filter($parsed['rows'], fn ($r) => ! isset($known[KeywordManager::normalize($r['keyword'])])));
        $summary = ['new' => count($new), 'existing' => count($parsed['rows']) - count($new), 'duplicates' => $parsed['duplicates'], 'invalid' => $parsed['invalid'], 'total' => $parsed['total'], 'sample' => array_map(fn ($r) => $r['keyword'], array_slice($new, 0, 8))];

        if (! $request->boolean('confirm')) {
            return response()->json(['imported' => false] + $summary);
        }
        $result = $this->manager->import($project, $parsed['rows']);

        return response()->json(['imported' => true, 'created' => $result['created'], 'merged' => $result['merged']] + $summary);
    }

    public function update(Request $request, Project $project, Keyword $keyword): JsonResponse
    {
        $this->authorize('manage', $project);
        $data = $request->validate([
            'intent' => ['nullable', 'string', Rule::in(SearchIntent::values())], 'tracked' => ['sometimes', 'boolean'],
            'tags' => ['sometimes', 'array', 'max:'.(int) config('seo.keywords.max_tags')], 'tags.*' => ['string', 'max:30'],
            'url' => ['sometimes', 'nullable', 'string', 'max:2048', 'regex:#^https?://[^\s]+\.[^\s]+$#i'],
        ]);
        $changes = [];
        foreach (['intent' => 'intent', 'tracked' => 'is_tracked', 'tags' => 'tags', 'url' => 'target_url'] as $in => $out) {
            if ($request->exists($in)) {
                $changes[$out] = $data[$in] ?? null;
            }
        }
        $this->manager->update($project, $keyword, $changes);

        return response()->json($this->explorer->detail($project, $keyword->refresh()));
    }

    public function destroy(Project $project, Keyword $keyword): JsonResponse
    {
        $this->authorize('manage', $project);
        $this->manager->delete($project, $keyword);

        return response()->json(['deleted' => true]);
    }

    /** Recalculates keywords, ranking history and opportunities from the data that is already imported. */
    public function refresh(Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        DetectOpportunitiesJob::dispatch($project->id);

        return response()->json(['queued' => true]);
    }

    public function connectProvider(Request $request, Project $project): JsonResponse
    {
        $this->authorize('administer', $project);
        $data = $request->validate(['provider' => ['required', Rule::in(array_keys(KeywordProviderManager::PROVIDERS))], 'api_key' => ['required', 'string', 'min:8', 'max:200']]);
        try {
            $this->providers->connect($project, $request->user(), $data['provider'], trim($data['api_key']));
        } catch (KeywordProviderException $e) {
            throw ValidationException::withMessages(['api_key' => $e->getMessage()]);
        }
        EnrichKeywordsJob::dispatch($project->id);

        return response()->json(['connected' => true, 'page' => $this->explorer->page($project, $request->user())['provider']]);
    }

    public function disconnectProvider(Request $request, Project $project): JsonResponse
    {
        $this->authorize('administer', $project);
        $this->providers->disconnect($project);

        return response()->json(['connected' => false, 'page' => $this->explorer->page($project, $request->user())['provider']]);
    }

    public function refreshProvider(Project $project): JsonResponse
    {
        $this->authorize('manage', $project);
        abort_if($this->providers->forProject($project) === null, 422, __('No keyword-data provider is connected.'));
        EnrichKeywordsJob::dispatch($project->id);

        return response()->json(['queued' => true]);
    }

    public function export(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('view', $project);
        $request->validate($this->listRules());
        $filters = $request->only(['q', 'intent', 'tracked', 'bucket', 'trend', 'tag']);
        $sort = (string) $request->query('sort', 'clicks');
        $dir = (string) $request->query('dir', 'desc');

        return response()->streamDownload(function () use ($project, $filters, $sort, $dir) {
            $out = fopen('php://output', 'w');
            Csv::bom($out);
            Csv::row($out, ['Keyword', 'Intent', 'Search volume', 'Difficulty', 'Position (28 days)', 'Previous position', 'Clicks', 'Impressions', 'CTR', 'Ranking URL', 'Tracked', 'Tags', 'Source']);
            for ($page = 1; $page <= 100; $page++) {
                $chunk = $this->explorer->rows($project, $filters, $sort, $dir, $page, 100);
                foreach ($chunk['rows'] as $r) {
                    Csv::row($out, [
                        Csv::cell($r['query']), Csv::cell($r['intent']), Csv::cell($r['volume'], 'number'), Csv::cell($r['difficulty'], 'number'), Csv::cell($r['position'], 'number'), Csv::cell($r['prev_position'], 'number'),
                        Csv::cell($r['clicks'], 'number'), Csv::cell($r['impressions'], 'number'), Csv::cell($r['impressions'] > 0 ? number_format($r['clicks'] / $r['impressions'] * 100, 2, '.', '').'%' : '', 'number'),
                        Csv::cell($r['url']), Csv::cell($r['tracked'], 'bool'), Csv::cell(implode('; ', $r['tags'])), Csv::cell($r['source']),
                    ]);
                }
                if ($page >= $chunk['pages']) {
                    break;
                }
            }
            fclose($out);
        }, 'keywords-'.now('UTC')->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** PDF export of the current filtered list: the first PDF_MAX_ROWS rows (the CSV has every keyword). */
    public function exportPdf(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $request->validate($this->listRules());
        $filters = $request->only(['q', 'intent', 'tracked', 'bucket', 'trend', 'tag']);
        $sort = (string) $request->query('sort', 'clicks');
        $dir = (string) $request->query('dir', 'desc');

        $rows = [];
        $total = 0;
        for ($page = 1; $page <= self::PDF_MAX_ROWS / 100; $page++) {
            $chunk = $this->explorer->rows($project, $filters, $sort, $dir, $page, 100);
            $total = $chunk['total'];
            array_push($rows, ...$chunk['rows']);
            if ($page >= $chunk['pages']) {
                break;
            }
        }

        return Pdf::loadView('keywords.pdf', [
            'project' => $project,
            'rows' => $rows,
            'total' => $total,
            'max' => self::PDF_MAX_ROWS,
            'activeFilters' => array_filter($filters),
            'hasProvider' => collect($rows)->contains(fn ($r) => $r['volume'] !== null || $r['difficulty'] !== null),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->download('keywords-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-'.now('UTC')->toDateString().'.pdf');
    }

    /** @return array<string, mixed> */
    private function listRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'], 'intent' => ['nullable', 'string', 'max:20'], 'tracked' => ['nullable', 'in:tracked,untracked'], 'bucket' => ['nullable', 'in:'.implode(',', KeywordExplorer::BUCKETS)],
            'trend' => ['nullable', 'in:improving,declining,stable'], 'tag' => ['nullable', 'string', 'max:30'], 'sort' => ['nullable', 'in:'.implode(',', KeywordExplorer::SORTS)], 'dir' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'per' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
