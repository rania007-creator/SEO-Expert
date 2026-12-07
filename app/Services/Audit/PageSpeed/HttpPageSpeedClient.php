<?php

declare(strict_types=1);

namespace App\Services\Audit\PageSpeed;

use App\Contracts\PageSpeedClient;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Real PageSpeed Insights v5 client. The key stays in .env and is never logged. */
class HttpPageSpeedClient implements PageSpeedClient
{
    private const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    public function enabled(): bool
    {
        return (string) config('seo.audit.pagespeed.key') !== '';
    }

    public function analyze(string $url, string $strategy = 'mobile'): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        try {
            $response = Http::timeout(60)->acceptJson()->get(self::ENDPOINT, [
                'url' => $url, 'strategy' => $strategy, 'category' => 'performance', 'key' => config('seo.audit.pagespeed.key'),
            ]);
            if (! $response->ok()) {
                return null;
            }
            $lighthouse = (array) $response->json('lighthouseResult');
            $audit = fn (string $id) => $lighthouse['audits'][$id]['numericValue'] ?? null;
            $score = $lighthouse['categories']['performance']['score'] ?? null;

            return [
                'performance_score' => $score !== null ? (int) round($score * 100) : null,
                'lcp_ms' => ($v = $audit('largest-contentful-paint')) !== null ? (int) round($v) : null,
                'cls' => ($v = $audit('cumulative-layout-shift')) !== null ? round((float) $v, 3) : null,
                'fcp_ms' => ($v = $audit('first-contentful-paint')) !== null ? (int) round($v) : null,
                'tbt_ms' => ($v = $audit('total-blocking-time')) !== null ? (int) round($v) : null,
                'strategy' => $strategy,
            ];
        } catch (Throwable $e) {
            // The request URL contains the key: report only the class, never the message.
            report(new \RuntimeException('PageSpeed request failed ('.$e::class.')'));

            return null;
        }
    }
}
