<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class SchemaMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'SCHEMA_MISSING';
    }

    public function title(): string
    {
        return 'No structured data';
    }

    public function explanation(): string
    {
        return 'The page has no structured data (schema.org markup), although pages of this kind usually benefit from it.';
    }

    public function whyItMatters(): string
    {
        return 'Structured data helps search engines understand the page and can unlock rich results such as ratings, prices or FAQs.';
    }

    public function howToFix(): array
    {
        return [
            'Add JSON-LD markup that fits the page (Article, Product, Service, FAQPage, Organization ...).',
            'Test it with Google\'s Rich Results Test.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $paths = array_map('strtolower', (array) config('seo.onpage.schema_paths'));
        foreach ($ctx->indexablePages()->whereRaw('(schema_types IS NULL OR JSON_LENGTH(schema_types) = 0)')->orderBy('id')->cursor() as $page) {
            $segment = strtolower(explode('/', trim((string) parse_url($page->url, PHP_URL_PATH), '/'))[0]);
            $segment = preg_replace('/\.[a-z0-9]+$/', '', $segment);
            if ($segment === '' || in_array($segment, $paths, true)) {
                yield $this->forPage($page, [
                    'current' => 'no structured data', 'expected' => 'schema.org markup',
                    'details' => $segment === '' ? 'The home page has no structured data (an Organization or WebSite markup is a good start).' : 'Pages in this section usually carry structured data.',
                ]);
            }
        }
    }
}
