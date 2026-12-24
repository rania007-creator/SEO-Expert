<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use Closure;

final class FetchOptions
{
    /**
     * @param  (Closure(string): bool)|null  $allowHop  asked before a redirect is followed; return false to stop
     *                                                  (the result then has error "redirect_blocked")
     * @param  array<string, string>  $headers  extra request headers (Module 11: `Cache-Control: no-cache` for verification re-fetches)
     */
    public function __construct(
        public bool $followRedirects = true,
        public ?int $maxRedirects = null,
        public ?int $maxBodyKb = null,
        public ?int $timeout = null,
        public ?Closure $allowHop = null,
        public array $headers = [],
    ) {}
}
