<?php

declare(strict_types=1);

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Project;
use App\Services\OnPage\OnPageFilter;
use App\Support\Csv;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV export of the On-Page table (guide M4.9). Honours the filters and sort of the screen; only this project's crawl. */
class OnPageExportController extends Controller
{
    use ResolvesAuditCrawl;

    /** column => [heading, type] */
    public const COLUMNS = [
        'url' => ['URL', 'text'], 'seo_score' => ['SEO Score', 'number'], 'title' => ['Title', 'text'], 'title_length' => ['Title Length', 'number'],
        'meta_description' => ['Meta Description', 'text'], 'meta_length' => ['Description Length', 'number'], 'h1_count' => ['H1 Count', 'number'],
        'h1' => ['H1', 'text'], 'word_count' => ['Words', 'number'], 'readability' => ['Reading Ease', 'number'], 'target_keyword' => ['Target Keyword', 'text'],
        'inbound_links' => ['Inbound Links', 'number'], 'onpage_issues' => ['Open On-Page Issues', 'number'], 'is_indexable' => ['Indexable', 'bool'],
    ];

    public function __invoke(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('view', $project);

        $crawl = $this->auditCrawl($request, $project);
        abort_if($crawl === null, 404);

        $filters = OnPageFilter::filters($request);
        [$sort, $direction] = OnPageFilter::sort($request);
        $filename = 'on-page-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-crawl-'.$crawl->id.'.csv';

        return response()->streamDownload(function () use ($crawl, $filters, $sort, $direction) {
            $out = fopen('php://output', 'w');
            Csv::bom($out);
            Csv::row($out, array_values(array_map(fn (array $c) => $c[0], self::COLUMNS)));

            $query = OnPageFilter::order(OnPageFilter::withIssueCount(OnPageFilter::apply(OnPageFilter::base($crawl->id), $filters)->select([
                'id', 'url', 'title', 'meta_description', 'h1_count', 'h1', 'word_count', 'readability', 'target_keyword', 'inbound_links', 'seo_score', 'is_indexable',
            ])), $sort, $direction);

            /** @var Page $page */
            foreach ($query->cursor() as $page) {
                $values = [
                    'url' => $page->url, 'seo_score' => $page->seo_score, 'title' => $page->title, 'title_length' => mb_strlen(trim((string) $page->title)),
                    'meta_description' => $page->meta_description, 'meta_length' => mb_strlen(trim((string) $page->meta_description)), 'h1_count' => $page->h1_count,
                    'h1' => implode(' | ', (array) $page->h1), 'word_count' => $page->word_count, 'readability' => $page->readability, 'target_keyword' => $page->target_keyword,
                    'inbound_links' => $page->inbound_links, 'onpage_issues' => $page->getAttribute('onpage_issues'), 'is_indexable' => $page->is_indexable,
                ];
                Csv::row($out, array_map(fn (string $column) => Csv::cell($values[$column], self::COLUMNS[$column][1]), array_keys(self::COLUMNS)));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
