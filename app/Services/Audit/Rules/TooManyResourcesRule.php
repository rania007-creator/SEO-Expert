<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class TooManyResourcesRule extends AbstractRule
{
    public function code(): string
    {
        return 'TOO_MANY_RESOURCES';
    }

    public function title(): string
    {
        return 'Too many files on one page';
    }

    public function explanation(): string
    {
        return 'The page loads a very large number of scripts, style sheets and images.';
    }

    public function whyItMatters(): string
    {
        return 'Every file is another request, which slows down loading, especially on mobile connections.';
    }

    public function howToFix(): array
    {
        return [
            'Combine or remove scripts and style sheets you do not need.',
            'Lazy-load images below the fold and use modern formats.',
            'Disable plugins that add files to every page.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $limit = (int) $ctx->threshold('max_resources');

        $query = $ctx->htmlPages()->whereRaw('(scripts_count + stylesheets_count + images_count) > ?', [$limit]);
        foreach ($query->orderBy('id')->cursor() as $page) {
            $total = $page->scripts_count + $page->stylesheets_count + $page->images_count;
            yield $this->forPage($page, [
                'current' => $total.' files', 'expected' => $limit.' files or fewer',
                'details' => "$page->scripts_count scripts, $page->stylesheets_count style sheets and $page->images_count images.",
                'scripts' => $page->scripts_count, 'stylesheets' => $page->stylesheets_count, 'images' => $page->images_count,
            ]);
        }
    }
}
