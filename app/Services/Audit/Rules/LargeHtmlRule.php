<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class LargeHtmlRule extends AbstractRule
{
    public function code(): string
    {
        return 'LARGE_HTML';
    }

    public function title(): string
    {
        return 'Very large HTML page';
    }

    public function explanation(): string
    {
        return 'The HTML document itself (without images) is very large.';
    }

    public function whyItMatters(): string
    {
        return 'Large pages load slowly, especially on mobile, and search engines may stop reading before the end.';
    }

    public function howToFix(): array
    {
        return [
            'Remove unused code, inline scripts and styles, and repeated blocks.',
            'Split very long pages or load long lists on demand.',
            'Enable compression (gzip or brotli) on your server.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $limitKb = (int) $ctx->threshold('large_html_kb');

        foreach ($ctx->htmlPages()->where('size_bytes', '>', $limitKb * 1024)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => round($page->size_bytes / 1024).' KB', 'expected' => $limitKb.' KB or less',
                'details' => 'The HTML is '.round($page->size_bytes / 1024).' KB.',
            ]);
        }
    }
}
