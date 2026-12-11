<?php

declare(strict_types=1);

namespace App\Services\OnPage;

use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The filters and sort order of the On-Page table. One place, so the table and the CSV always show the same rows. */
class OnPageFilter
{
    public const SORTS = ['score', 'url', 'title_length', 'meta_length', 'h1_count', 'word_count', 'inbound_links', 'issues'];

    /** filter value => [label, rule codes]: a page matches when it has an open issue of one of the rules. */
    public const ISSUES = [
        'any' => ['Any on-page or content issue', null],
        'missing_title' => ['Missing title', ['TITLE_MISSING']],
        'duplicate_title' => ['Duplicate title', ['TITLE_DUPLICATE']],
        'title_length' => ['Title too short or too long', ['TITLE_TOO_SHORT', 'TITLE_TOO_LONG']],
        'missing_meta' => ['Missing description', ['META_MISSING']],
        'duplicate_meta' => ['Duplicate description', ['META_DUPLICATE']],
        'meta_length' => ['Description too short or too long', ['META_TOO_SHORT', 'META_TOO_LONG']],
        'no_h1' => ['No H1', ['H1_MISSING']],
        'multiple_h1' => ['Several H1', ['H1_MULTIPLE']],
        'heading_skip' => ['Skipped heading level', ['HEADING_SKIP']],
        'thin' => ['Thin content', ['THIN_CONTENT']],
        'duplicate_content' => ['Duplicate or near-duplicate text', ['DUPLICATE_CONTENT', 'NEAR_DUPLICATE_CONTENT']],
        'no_alt' => ['Images without alt text', ['IMG_ALT_MISSING']],
        'no_viewport' => ['No mobile viewport', ['VIEWPORT_MISSING']],
        'few_links' => ['Few internal links', ['LOW_INTERNAL_LINKS']],
        'keyword' => ['Target keyword missing', ['TARGET_KEYWORD_MISSING_IN_TITLE', 'TARGET_KEYWORD_MISSING_IN_H1']],
    ];

    /** @return array{q: string, issue: string, score: string, keyword: string} */
    public static function filters(Request $request): array
    {
        $in = fn (string $key, array $allowed) => in_array($request->query($key), $allowed, true) ? (string) $request->query($key) : '';

        return [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 200),
            'issue' => $in('issue', array_keys(self::ISSUES)),
            'score' => $in('score', ['poor', 'fair', 'good']),
            'keyword' => $in('keyword', ['yes', 'no']),
        ];
    }

    /** @return array{0: string, 1: string} */
    public static function sort(Request $request): array
    {
        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : 'score';

        return [$sort, $request->query('dir') === 'desc' ? 'desc' : 'asc'];   // the lowest scores come first by default
    }

    /**
     * The pages the On-Page analysis is about: requested HTML pages of the crawl.
     *
     * @return Builder<Page>
     */
    public static function base(int $crawlId): Builder
    {
        return Page::query()->where('crawl_id', $crawlId)->where('blocked_by_robots', false)
            ->whereBetween('status_code', [200, 299])->where('content_type', 'like', '%html%');
    }

    /**
     * @param  Builder<Page>  $query
     * @param  array<string, string>  $filters
     * @return Builder<Page>
     */
    public static function apply(Builder $query, array $filters): Builder
    {
        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';
        [$poor, $fair] = [(int) config('seo.onpage.score_bands.poor'), (int) config('seo.onpage.score_bands.fair')];

        $query->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('url', 'like', $like($filters['q']))->orWhere('title', 'like', $like($filters['q']))))
            ->when($filters['score'] === 'poor', fn ($q) => $q->where('seo_score', '<', $poor))
            ->when($filters['score'] === 'fair', fn ($q) => $q->whereBetween('seo_score', [$poor, $fair - 1]))
            ->when($filters['score'] === 'good', fn ($q) => $q->where('seo_score', '>=', $fair))
            ->when($filters['keyword'] === 'yes', fn ($q) => $q->whereNotNull('target_keyword'))
            ->when($filters['keyword'] === 'no', fn ($q) => $q->whereNull('target_keyword'));

        if ($filters['issue'] !== '') {
            $codes = self::ISSUES[$filters['issue']][1];
            $query->whereExists(function ($sub) use ($codes) {
                $sub->select(DB::raw(1))->from('issues')->whereColumn('issues.page_id', 'pages.id')->where('issues.status', 'open')
                    ->when($codes !== null, fn ($i) => $i->whereIn('issues.rule_code', $codes), fn ($i) => $i->whereIn('issues.group', ['on_page', 'content']));
            });
        }

        return $query;
    }

    /**
     * Adds the count of open on-page / content issues as `onpage_issues` and applies the sort.
     *
     * @param  Builder<Page>  $query
     * @return Builder<Page>
     */
    public static function withIssueCount(Builder $query): Builder
    {
        return $query->addSelect(['onpage_issues' => DB::table('issues')->selectRaw('COUNT(*)')->whereColumn('issues.page_id', 'pages.id')
            ->where('issues.status', 'open')->whereIn('issues.group', ['on_page', 'content'])]);
    }

    /** @param Builder<Page> $query @return Builder<Page> */
    public static function order(Builder $query, string $sort, string $direction): Builder
    {
        $column = match ($sort) {
            'score' => 'seo_score', 'title_length' => DB::raw('CHAR_LENGTH(IFNULL(title, ""))'), 'meta_length' => DB::raw('CHAR_LENGTH(IFNULL(meta_description, ""))'),
            'issues' => 'onpage_issues', default => $sort,
        };

        return $query->orderBy($column, $direction)->orderBy('id');
    }
}
