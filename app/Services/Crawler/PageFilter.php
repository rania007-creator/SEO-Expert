<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Models\Crawl;
use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/**
 * The filters and sort order of the crawl entries. One place, so the table, the CSV and the PDF always show the same rows.
 */
class PageFilter
{
    public const SORTS = ['url', 'status_code', 'depth', 'response_time_ms', 'word_count', 'inbound_links', 'title'];

    /** @return array{q: string, status: string, indexable: string, depth: string, sitemap: string, orphan: string} */
    public static function filters(Request $request): array
    {
        $yesNo = fn (string $key) => in_array($request->query($key), ['yes', 'no'], true) ? (string) $request->query($key) : '';
        $status = (string) $request->query('status', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($status, ['2xx', '3xx', '4xx', '5xx', 'error', 'blocked'], true) ? $status : '',
            'indexable' => $yesNo('indexable'),
            'depth' => ctype_digit((string) $request->query('depth', '')) ? (string) $request->query('depth') : '',
            'sitemap' => $yesNo('sitemap'),
            'orphan' => $yesNo('orphan'),
        ];
    }

    /** @return array{0: string, 1: string} column and direction */
    public static function sort(Request $request): array
    {
        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : 'depth';

        return [$sort, $request->query('dir') === 'desc' ? 'desc' : 'asc'];
    }

    /**
     * @param  Builder<Page>|HasMany<Page, Crawl>  $query
     * @param  array<string, string>  $filters
     */
    public static function apply($query, array $filters)
    {
        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';

        return $query
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('url', 'like', $like($filters['q']))->orWhere('title', 'like', $like($filters['q']))))
            ->when($filters['status'] !== '', fn ($q) => match ($filters['status']) {
                '2xx', '3xx', '4xx', '5xx' => $q->whereBetween('status_code', [(int) $filters['status'][0] * 100, (int) $filters['status'][0] * 100 + 99]),
                'error' => $q->whereNull('status_code')->where('blocked_by_robots', false),
                'blocked' => $q->where('blocked_by_robots', true),
                default => $q,
            })
            ->when($filters['indexable'] !== '', fn ($q) => $q->where('is_indexable', $filters['indexable'] === 'yes'))
            ->when($filters['depth'] !== '', fn ($q) => $q->where('depth', (int) $filters['depth']))
            ->when($filters['sitemap'] !== '', fn ($q) => $q->where('in_sitemap', $filters['sitemap'] === 'yes'))
            ->when($filters['orphan'] !== '', fn ($q) => $q->where('is_orphan', $filters['orphan'] === 'yes'));
    }
}
