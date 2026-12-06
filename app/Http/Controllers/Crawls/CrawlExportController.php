<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use App\Services\Crawler\PageFilter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV export of the crawl entries (FR-45). Honours the filters and sort order of the page it was started from.
 * Every column has a plain-language heading, one value per cell, and the same number of cells on every row.
 */
class CrawlExportController extends Controller
{
    /** column => [heading, type]; type: text | number | bool */
    public const COLUMNS = [
        'url' => ['URL', 'text'],
        'status_code' => ['Status Code', 'number'],
        'fetch_error' => ['Fetch Error', 'text'],
        'blocked_by_robots' => ['Blocked by robots.txt', 'bool'],
        'depth' => ['Depth', 'number'],
        'title' => ['Title', 'text'],
        'meta_description' => ['Meta Description', 'text'],
        'h1_count' => ['H1 Count', 'number'],
        'word_count' => ['Words', 'number'],
        'is_indexable' => ['Indexable', 'bool'],
        'canonical_url' => ['Canonical URL', 'text'],
        'robots_meta' => ['Meta Robots', 'text'],
        'x_robots_tag' => ['X-Robots-Tag', 'text'],
        'content_type' => ['Content Type', 'text'],
        'response_time_ms' => ['Response Time (ms)', 'number'],
        'size_bytes' => ['Size (bytes)', 'number'],
        'final_url' => ['Final URL', 'text'],
        'inbound_links' => ['Inbound Links', 'number'],
        'outbound_internal' => ['Internal Links', 'number'],
        'outbound_external' => ['External Links', 'number'],
        'in_sitemap' => ['In Sitemap', 'bool'],
        'is_orphan' => ['Orphan Page', 'bool'],
        'has_viewport' => ['Viewport Tag', 'bool'],
    ];

    public function __invoke(Request $request, Project $project, Crawl $crawl): StreamedResponse
    {
        $this->authorize('view', $project);

        $filters = PageFilter::filters($request);
        [$sort, $direction] = PageFilter::sort($request);
        $columns = array_keys(self::COLUMNS);
        $filename = 'pages-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-crawl-'.$crawl->id.'.csv';

        return response()->streamDownload(function () use ($crawl, $filters, $sort, $direction, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel reads non-ASCII text correctly
            $this->row($out, array_map(fn (array $c) => $c[0], self::COLUMNS));

            // chunkById needs the id order; the chosen sort is applied inside each chunk query via a fixed id order, so the
            // export is complete and stable. The sort of the screen is honoured by sorting the filtered ids first.
            $ids = PageFilter::apply($crawl->pages(), $filters)->orderBy($sort, $direction)->orderBy('id')->pluck('id');
            foreach ($ids->chunk(1000) as $chunk) {
                $pages = Page::query()->whereIn('id', $chunk)->select([...$columns, 'id'])->get()->keyBy('id');
                foreach ($chunk as $id) {
                    $page = $pages[$id];
                    $this->row($out, array_map(fn (string $column) => $this->cell($page->{$column}, self::COLUMNS[$column][1]), $columns));
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param resource $out */
    private function row($out, array $cells): void
    {
        // Comma separated, every cell quoted when needed, CRLF line ends, no escape character (so a backslash is just text).
        fputcsv($out, $cells, ',', '"', '', "\r\n");
    }

    /** Crawled text is untrusted: a leading = + - @ would run as a formula in Excel, so it is neutralised. */
    private function cell(mixed $value, string $type): string
    {
        if ($type === 'bool') {
            return $value ? 'Yes' : 'No';
        }
        if ($value === null || $value === '') {
            return '';
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));   // one line per row, never a broken row
        if ($type === 'text' && preg_match('/^[=+\-@\t\r]/', $text)) {
            return "'".$text;
        }

        return $text;
    }
}
