<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use App\Services\Content\MinHash;

/**
 * Pages whose text is almost the same (shingle similarity at or above the threshold) but not identical (identical pages are
 * DUPLICATE_CONTENT). Candidate pairs come from LSH banding of the stored MinHash signatures, so the work grows with the
 * number of similar pages, not with the square of the number of pages.
 */
class NearDuplicateContentRule extends AbstractRule
{
    public function code(): string
    {
        return 'NEAR_DUPLICATE_CONTENT';
    }

    public function title(): string
    {
        return 'Near-duplicate content';
    }

    public function explanation(): string
    {
        return 'The text of this page is almost the same as the text of another page, with only small differences.';
    }

    public function whyItMatters(): string
    {
        return 'Pages that say nearly the same thing compete with each other in search results and dilute each other\'s ranking.';
    }

    public function howToFix(): array
    {
        return [
            'Merge the pages into one stronger page and redirect the other (301).',
            'Or rewrite them so each page covers a different topic or question.',
            'If one page has to stay a variant of the other, add a canonical tag that points to the main page.',
        ];
    }

    public function actionHint(): string
    {
        return 'canonical_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $threshold = (float) $ctx->threshold('near_duplicate_similarity');
        $cap = (int) config('seo.onpage.near_duplicate_bucket_cap');
        $samples = (int) config('seo.audit.evidence_samples');

        // Pass 1: bucket the pages by LSH band; keep every signature (64 ints) in memory in a compact form.
        $buckets = [];
        $signatures = [];
        $hashes = [];
        foreach ($ctx->indexablePages()->whereNotNull('shingle_signature')->addSelect('shingle_signature')->orderBy('id')->cursor() as $page) {
            $signature = $page->shingle_signature;
            if (! is_array($signature) || count($signature) !== MinHash::SIGNATURE_SIZE) {
                continue;
            }
            $signatures[$page->id] = $signature;
            $hashes[$page->id] = $page->content_hash;
            foreach (MinHash::bandKeys($signature) as $key) {
                $buckets[$key][] = $page->id;
            }
        }

        // Candidate pairs: pages sharing a bucket, verified with the full signature. Identical text is left to DUPLICATE_CONTENT.
        $partners = [];
        foreach ($buckets as $ids) {
            $n = count($ids);
            if ($n < 2 || $n > $cap) {
                continue;
            }
            for ($i = 0; $i < $n - 1; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    [$a, $b] = [$ids[$i], $ids[$j]];
                    if (isset($partners[$a][$b]) || ($hashes[$a] !== null && $hashes[$a] === $hashes[$b])) {
                        continue;
                    }
                    $similarity = MinHash::similarity($signatures[$a], $signatures[$b]);
                    if ($similarity >= $threshold) {
                        $partners[$a][$b] = $partners[$b][$a] = $similarity;
                    }
                }
            }
        }
        unset($buckets, $signatures);
        if ($partners === []) {
            return;
        }

        foreach ($ctx->pages()->whereIn('id', array_keys($partners))->orderBy('id')->cursor() as $page) {
            $matches = $partners[$page->id];
            arsort($matches);
            $urls = $ctx->pages()->whereIn('id', array_slice(array_keys($matches), 0, $samples))->pluck('url', 'id');
            $list = [];
            foreach (array_slice($matches, 0, $samples, true) as $id => $similarity) {
                $list[] = ['url' => (string) ($urls[$id] ?? ''), 'similarity' => (int) round($similarity * 100)];
            }
            $best = (int) round(reset($matches) * 100);

            yield $this->forPage($page, [
                'current' => 'up to '.$best.'% similar', 'expected' => 'below '.(int) round($threshold * 100).'% similarity',
                'details' => 'The text is very similar to '.count($matches).' other page(s).',
                'partners' => array_column($list, 'url'), 'partner_count' => count($matches), 'similar_pages' => $list,
            ]);
        }
    }
}
