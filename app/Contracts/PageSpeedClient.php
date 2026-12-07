<?php

declare(strict_types=1);

namespace App\Contracts;

/** Google PageSpeed Insights (Core Web Vitals). Optional: the audit works without it. */
interface PageSpeedClient
{
    /** False when no API key is configured: the audit then skips Core Web Vitals. */
    public function enabled(): bool;

    /**
     * Lab and field signals for one URL, or null when the request failed.
     *
     * @return array{performance_score: int|null, lcp_ms: int|null, cls: float|null, fcp_ms: int|null, tbt_ms: int|null, strategy: string}|null
     */
    public function analyze(string $url, string $strategy = 'mobile'): ?array;
}
