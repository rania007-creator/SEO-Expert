<?php

declare(strict_types=1);

namespace App\Services\OnPage;

use App\Models\Crawl;
use App\Models\Project;
use App\Services\Audit\CrawlContext;
use App\Services\Content\Keywords;
use Illuminate\Support\Facades\DB;

/**
 * Site-wide facts a page needs for its checklist: median word count, which titles / descriptions / texts are shared, and
 * the thresholds in force for the project. Built once per crawl (and once per page view).
 */
final class SiteContext
{
    /**
     * @param  array<string, int|float>  $thresholds
     * @param  array<string, bool>  $duplicateTitles  normalized title => true
     * @param  array<string, bool>  $duplicateMeta
     * @param  array<string, bool>  $duplicateContent  content hash => true
     * @param  list<string>  $projectKeywords
     */
    public function __construct(
        public readonly Crawl $crawl,
        public readonly Project $project,
        public readonly array $thresholds,
        public readonly int $medianWords,
        public readonly array $duplicateTitles,
        public readonly array $duplicateMeta,
        public readonly array $duplicateContent,
        public readonly array $projectKeywords,
    ) {}

    public static function build(Crawl $crawl): self
    {
        $project = $crawl->project;
        $pages = fn () => DB::table('pages')->where('crawl_id', $crawl->id)->where('blocked_by_robots', false)
            ->whereBetween('status_code', [200, 299])->where('content_type', 'like', '%html%')->where('is_indexable', true);

        $dupes = function (string $column) use ($pages): array {
            $key = "LOWER(TRIM(`$column`))";

            return $pages()->whereRaw("TRIM(IFNULL(`$column`, '')) != ''")->groupByRaw($key)->havingRaw('COUNT(*) > 1')
                ->select(DB::raw("$key AS k"))->pluck('k')->mapWithKeys(fn ($k) => [(string) $k => true])->all();
        };

        return new self(
            $crawl, $project, CrawlContext::thresholdsFor($project), self::median($pages()->where('word_count', '>', 0)->pluck('word_count')->map(fn ($n) => (int) $n)->all()),
            $dupes('title'), $dupes('meta_description'), $dupes('content_hash'), Keywords::projectKeywords($project->settings),
        );
    }

    /** @param list<int> $values */
    public static function median(array $values): int
    {
        if ($values === []) {
            return 0;
        }
        sort($values);
        $n = count($values);

        return $n % 2 === 1 ? $values[intdiv($n, 2)] : (int) round(($values[$n / 2 - 1] + $values[$n / 2]) / 2);
    }

    public function threshold(string $key): int|float
    {
        return $this->thresholds[$key] ?? config('seo.rules.thresholds.'.$key, 0);
    }
}
