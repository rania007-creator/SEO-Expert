<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class SlowResponseRule extends AbstractRule
{
    public function code(): string
    {
        return 'SLOW_RESPONSE';
    }

    public function title(): string
    {
        return 'Slow server response';
    }

    public function explanation(): string
    {
        return 'The server took a long time to start sending this page.';
    }

    public function whyItMatters(): string
    {
        return 'Slow pages frustrate visitors and are a ranking factor. Slow servers also make search engines crawl less of your site.';
    }

    public function howToFix(): array
    {
        return [
            'Enable page caching (a caching plugin or server-side cache).',
            'Check for slow database queries and heavy plugins.',
            'Consider better hosting or a CDN if many pages are slow.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $limit = (int) $ctx->threshold('slow_ms');

        foreach ($ctx->crawledPages()->whereNotNull('response_time_ms')->where('response_time_ms', '>', $limit)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $page->response_time_ms.' ms', 'expected' => $limit.' ms or less',
                'details' => 'The server needed '.$page->response_time_ms.' ms to answer.',
            ]);
        }
    }
}
