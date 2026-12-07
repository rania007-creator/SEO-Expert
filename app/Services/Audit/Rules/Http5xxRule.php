<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class Http5xxRule extends AbstractRule
{
    public function code(): string
    {
        return 'HTTP_5XX';
    }

    public function title(): string
    {
        return 'Server error (5xx)';
    }

    public function explanation(): string
    {
        return 'The page could not be delivered because your server failed (a 5xx error), or the server did not answer at all.';
    }

    public function whyItMatters(): string
    {
        return 'Visitors and search engines see an error instead of your content. Pages that keep failing are dropped from search results.';
    }

    public function howToFix(): array
    {
        return [
            'Open the page in a browser and check whether the error is still there.',
            'Look at your server or application error log at the time of the crawl.',
            'Fix the failing code, plugin or database problem, or ask your hosting provider for help.',
            'Run a new crawl to confirm the page now answers with status 200.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $query = $ctx->crawledPages()->where(fn ($q) => $q->whereBetween('status_code', [500, 599])
            ->orWhere(fn ($w) => $w->whereNull('status_code')->whereIn('fetch_error', ['timeout', 'connection_failed'])));

        foreach ($query->orderBy('id')->cursor() as $page) {
            $unreachable = $page->status_code === null;
            yield $this->forPage($page, [
                'current' => $unreachable ? str_replace('_', ' ', (string) $page->fetch_error) : $page->status_code,
                'expected' => 200,
                'details' => $unreachable ? 'The server did not answer in time.' : 'The server answered with a server error.',
            ], $unreachable ? 'unreachable' : '');
        }
    }
}
