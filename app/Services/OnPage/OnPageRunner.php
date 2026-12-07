<?php

declare(strict_types=1);

namespace App\Services\OnPage;

use App\Models\Crawl;
use App\Models\Page;
use Illuminate\Support\Facades\DB;

/**
 * The page-level part of an audit (guide M4.5): copies the keywords chosen in the UI onto the pages of the crawl, and after
 * the rules ran, scores every HTML page with the PageAnalyzer. Runs inside AuditRunner, so a re-run recalculates everything.
 */
class OnPageRunner
{
    public function __construct(private PageAnalyzer $analyzer) {}

    /** Page keywords are stored per project by address hash, so they survive new crawls. */
    public function applyKeywords(Crawl $crawl): void
    {
        $map = (array) ($crawl->project->settings['page_keywords'] ?? []);
        DB::table('pages')->where('crawl_id', $crawl->id)->update(['target_keyword' => null]);
        foreach ($map as $hash => $keyword) {
            if (is_string($hash) && is_string($keyword) && $keyword !== '') {
                DB::table('pages')->where('crawl_id', $crawl->id)->where('url_hash', $hash)->update(['target_keyword' => $keyword]);
            }
        }
    }

    /** Scores the pages; returns the summary that is also stored in the crawl's site facts. @return array<string, mixed> */
    public function scorePages(Crawl $crawl): array
    {
        $site = SiteContext::build($crawl);
        DB::table('pages')->where('crawl_id', $crawl->id)->update(['seo_score' => null]);

        $query = $crawl->pages()->getQuery()->where('blocked_by_robots', false)->whereBetween('status_code', [200, 299])->where('content_type', 'like', '%html%');
        $scores = [];
        $query->orderBy('id')->chunkById(200, function ($pages) use ($site, &$scores) {
            $images = DB::table('page_images')->whereIn('page_id', $pages->pluck('id'))->groupBy('page_id')
                ->selectRaw('page_id, COUNT(*) AS images, SUM(alt IS NULL) AS missing_alt, SUM(width IS NULL OR height IS NULL) AS no_dimensions')->get()->keyBy('page_id');

            foreach ($pages as $page) {
                $stats = $images[$page->id] ?? null;
                $score = $this->analyzer->score($this->analyzer->checklist($page, $site, [
                    'images' => (int) ($stats->images ?? 0), 'missing_alt' => (int) ($stats->missing_alt ?? 0), 'no_dimensions' => (int) ($stats->no_dimensions ?? 0),
                ]));
                DB::table('pages')->where('id', $page->id)->update(['seo_score' => $score]);
                if ($score !== null) {
                    $scores[] = $score;
                }
            }
        });

        $summary = self::summarise($scores, $site->medianWords);
        $facts = (array) ($crawl->site_facts ?? []);
        $facts['onpage'] = $summary;
        Crawl::whereKey($crawl->id)->update(['site_facts' => json_encode($facts)]);

        return $summary;
    }

    /**
     * @param  list<int>  $scores
     * @return array{analysed: int, average: int|null, median_words: int, bands: array{poor: int, fair: int, good: int}, histogram: list<int>}
     */
    public static function summarise(array $scores, int $medianWords): array
    {
        $bands = ['poor' => 0, 'fair' => 0, 'good' => 0];
        $histogram = array_fill(0, 10, 0);
        [$poor, $fair] = [(int) config('seo.onpage.score_bands.poor'), (int) config('seo.onpage.score_bands.fair')];
        foreach ($scores as $score) {
            $bands[$score < $poor ? 'poor' : ($score < $fair ? 'fair' : 'good')]++;
            $histogram[min(9, intdiv($score, 10))]++;
        }

        return [
            'analysed' => count($scores), 'average' => $scores === [] ? null : (int) round(array_sum($scores) / count($scores)),
            'median_words' => $medianWords, 'bands' => $bands, 'histogram' => $histogram,
        ];
    }

    /** Image counts of one page for its checklist. @return array{images: int, missing_alt: int, no_dimensions: int} */
    public function imageStats(int $pageId): array
    {
        $row = DB::table('page_images')->where('page_id', $pageId)
            ->selectRaw('COUNT(*) AS images, SUM(alt IS NULL) AS missing_alt, SUM(width IS NULL OR height IS NULL) AS no_dimensions')->first();

        return ['images' => (int) ($row->images ?? 0), 'missing_alt' => (int) ($row->missing_alt ?? 0), 'no_dimensions' => (int) ($row->no_dimensions ?? 0)];
    }

    /** Recalculates the score of one page (after its target keyword changed). */
    public function rescorePage(Page $page): ?int
    {
        $score = $this->analyzer->score($this->analyzer->checklist($page, SiteContext::build($page->crawl), $this->imageStats($page->id)));
        $page->forceFill(['seo_score' => $score])->save();

        return $score;
    }
}
