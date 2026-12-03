<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawls;

use App\Http\Controllers\Controller;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV export of the crawled pages (FR-45). */
class CrawlExportController extends Controller
{
    private const COLUMNS = [
        'url', 'status_code', 'fetch_error', 'blocked_by_robots', 'depth', 'title', 'meta_description', 'h1_count', 'word_count',
        'is_indexable', 'canonical_url', 'robots_meta', 'x_robots_tag', 'content_type', 'response_time_ms', 'size_bytes',
        'final_url', 'inbound_links', 'outbound_internal', 'outbound_external', 'in_sitemap', 'is_orphan', 'has_viewport',
    ];

    public function __invoke(Project $project, Crawl $crawl): StreamedResponse
    {
        $this->authorize('view', $project);

        $filename = 'pages-'.preg_replace('/[^a-z0-9.-]+/i', '-', $project->domain).'-crawl-'.$crawl->id.'.csv';

        return response()->streamDownload(function () use ($crawl) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel reads non-ASCII text correctly
            fputcsv($out, self::COLUMNS);

            $crawl->pages()->select([...self::COLUMNS, 'id'])->orderBy('id')->chunkById(1000, function ($pages) use ($out) {
                /** @var Page $page */
                foreach ($pages as $page) {
                    fputcsv($out, array_map(fn (string $column) => $this->cell($page->{$column}), self::COLUMNS));
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Crawled text is untrusted: a leading = + - @ would run as a formula in Excel, so it is neutralised. */
    private function cell(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        $text = (string) ($value ?? '');
        if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text)) {
            return "'".$text;
        }

        return $text;
    }
}
