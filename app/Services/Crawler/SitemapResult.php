<?php

declare(strict_types=1);

namespace App\Services\Crawler;

final class SitemapResult
{
    /**
     * @param  list<array{url: string, lastmod: string|null}>  $entries
     * @param  list<string>  $warnings
     */
    public function __construct(public array $entries = [], public array $warnings = []) {}
}
