<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Crawler\FetchOptions;
use App\Services\Crawler\FetchResult;

/**
 * Every outgoing request of the crawler, verification and sitemap reader goes through this contract, so tests
 * can swap in FakeHttpFetcher and nothing ever touches the real internet in the test suite.
 */
interface HttpFetcher
{
    /** Never throws for HTTP errors, timeouts or blocked addresses: those come back as a FetchResult. */
    public function fetch(string $url, ?FetchOptions $options = null): FetchResult;
}
