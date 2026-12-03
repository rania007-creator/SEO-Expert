<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use Closure;

final class FetchOptions
{
    /**
     * @param  (Closure(string): bool)|null  $allowHop  asked before a redirect is followed; return false to stop
     *                                                  (the result then has error "redirect_blocked")
     */
    public function __construct(
        public bool $followRedirects = true,
        public ?int $maxRedirects = null,
        public ?int $maxBodyKb = null,
        public ?int $timeout = null,
        public ?Closure $allowHop = null,
    ) {}
}
