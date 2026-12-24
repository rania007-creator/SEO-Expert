<?php

declare(strict_types=1);

/*
 * Module 10: applying approved actions to a connected website (WordPress REST API or the custom website API in docs/CUSTOM_API.md).
 * Every value here can be overridden in .env; the defaults are safe for small and medium websites.
 */
return [
    // HTTP limits for every request to the connected website.
    'timeout' => (int) env('WEBSITE_EXECUTION_TIMEOUT', 20),
    'connect_timeout' => (int) env('WEBSITE_EXECUTION_CONNECT_TIMEOUT', 10),

    // Page bodies larger than this are never edited (image alt text, internal links and headings inside the content).
    'max_content_kb' => (int) env('WEBSITE_EXECUTION_MAX_CONTENT_KB', 512),

    // Writes per project and minute, to protect the website. A write that would exceed it waits up to `rate_wait_seconds`, then fails with a reason.
    'writes_per_minute' => (int) env('WEBSITE_EXECUTION_WRITES_PER_MINUTE', 30),
    'rate_wait_seconds' => 60,

    // Safe retries: only the read-only steps before a write (find the page, read the current value) are retried after a temporary error.
    // A write is never repeated automatically, so the same change can never be applied twice.
    'read_retry_ms' => [500, 2000],

    // Custom website API: minimum token length and the replay window of the optional HMAC request signature.
    'custom_api_min_token_length' => 32,
    'signature_window_seconds' => 300,
];
