<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class HttpsNotUsedRule extends AbstractRule
{
    public function code(): string
    {
        return 'HTTPS_NOT_USED';
    }

    public function title(): string
    {
        return 'Website does not use HTTPS';
    }

    public function explanation(): string
    {
        return 'Your website is served over plain http:// instead of the secure https:// protocol.';
    }

    public function whyItMatters(): string
    {
        return 'Browsers label http sites "Not secure", visitors lose trust, and search engines prefer secure sites.';
    }

    public function howToFix(): array
    {
        return [
            'Install an SSL/TLS certificate (many hosts offer one for free).',
            'Redirect every http:// address to its https:// version with a 301 redirect.',
            'Update the website address in your CMS and in this project to https://.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        if (str_starts_with(strtolower($ctx->project->base_url), 'http://')) {
            yield $this->forSite([
                'url' => $ctx->project->base_url, 'current' => 'http', 'expected' => 'https',
                'details' => 'The website address starts with http://.',
            ]);
        }
    }
}
