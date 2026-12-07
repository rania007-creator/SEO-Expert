<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class MixedContentRule extends AbstractRule
{
    public function code(): string
    {
        return 'MIXED_CONTENT';
    }

    public function title(): string
    {
        return 'Insecure resources on a secure page (mixed content)';
    }

    public function explanation(): string
    {
        return 'The page is delivered over https but loads images, scripts or styles over insecure http.';
    }

    public function whyItMatters(): string
    {
        return 'Browsers may block the insecure files or warn visitors, which breaks the page and hurts trust.';
    }

    public function howToFix(): array
    {
        return [
            'Find the resources that start with http:// in the page source.',
            'Change them to https:// (or to relative addresses).',
            'Make sure the other server supports https; otherwise host the file yourself.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->htmlPages()->where('mixed_content_count', '>', 0)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $page->mixed_content_count.' insecure resource(s)', 'expected' => '0',
                'details' => 'This https page loads '.$page->mixed_content_count.' resource(s) over http.',
                'count' => $page->mixed_content_count,
            ]);
        }
    }
}
