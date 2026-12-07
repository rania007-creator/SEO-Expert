<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class RobotsTxtMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'ROBOTS_TXT_MISSING';
    }

    public function title(): string
    {
        return 'robots.txt file missing';
    }

    public function explanation(): string
    {
        return 'Your website has no robots.txt file.';
    }

    public function whyItMatters(): string
    {
        return 'Without it you cannot tell search engines which areas to skip, and cannot point them to your sitemap.';
    }

    public function howToFix(): array
    {
        return [
            'Create a text file named robots.txt in the root of your website.',
            'At minimum add "User-agent: *" and a "Sitemap:" line with the address of your sitemap.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        if ($ctx->siteFact('robots') === 'missing') {
            yield $this->forSite(['url' => rtrim($ctx->project->base_url, '/').'/robots.txt', 'current' => 'not found', 'expected' => 'a robots.txt file', 'details' => 'robots.txt answered with "not found".']);
        }
    }
}
