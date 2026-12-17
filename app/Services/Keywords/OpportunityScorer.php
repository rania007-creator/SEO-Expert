<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/**
 * Opportunity score 0–100 (guide §6.4): impact × confidence × ease.
 *  impact     = min(100, 100 × log10(1 + gain) / log10(1 + gain_cap))   (gain = estimated extra clicks per window)
 *  confidence = 0.5 base, +0.2 when crawl and search data agree (the URL is a crawled page), +0.15 because every detector is deterministic; capped at 1
 *  ease       = easy 1.0 / medium 0.6 / hard 0.3 per opportunity type (config('seo.keywords.ease'))
 * Priority: score ≥ priority.high_min → high; ≥ priority.medium_min → medium; otherwise low.
 */
final class OpportunityScorer
{
    public function impact(float $gain): int
    {
        $cap = max(1, (int) config('seo.opportunity.gain_cap'));

        return (int) round(min(100.0, 100 * log10(1 + max(0.0, $gain)) / log10(1 + $cap)));
    }

    public function confidence(bool $crawlAndSearch): float
    {
        $c = (array) config('seo.keywords.confidence');

        return min(1.0, (float) $c['base'] + ($crawlAndSearch ? (float) $c['crawl_and_search'] : 0.0) + (float) $c['deterministic']);
    }

    public function ease(string $type): float
    {
        $level = (string) (config('seo.keywords.ease')[$type] ?? 'medium');

        return (float) (config('seo.opportunity.ease')[$level] ?? 0.6);
    }

    public function score(string $type, float $gain, bool $crawlAndSearch): int
    {
        return (int) round(max(0.0, min(100.0, $this->impact($gain) * $this->confidence($crawlAndSearch) * $this->ease($type))));
    }

    public function priority(int $score): string
    {
        return $score >= (int) config('seo.priority.high_min') ? 'high' : ($score >= (int) config('seo.priority.medium_min') ? 'medium' : 'low');
    }
}
