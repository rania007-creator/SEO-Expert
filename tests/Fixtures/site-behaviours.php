<?php

/**
 * Dynamic behaviours of the fixture website that cannot be plain files. Shared by tests/Fixtures/router.php
 * (the php -S server used for manual QA) and tests/Support/FixtureSite.php (the in-memory fake used by tests),
 * so both always behave identically.
 *
 * path => ['status' => int, 'location' => string?, 'type' => string?, 'body' => string?]
 */
return [
    // Redirect chain of three hops: start -> 2 -> 3 -> final page.
    '/redirect-start' => ['status' => 301, 'location' => '/redirect-2'],
    '/redirect-2' => ['status' => 302, 'location' => '/redirect-3'],
    '/redirect-3' => ['status' => 301, 'location' => '/redirect-final.html'],

    // Redirect loop.
    '/loop-a' => ['status' => 302, 'location' => '/loop-b'],
    '/loop-b' => ['status' => 302, 'location' => '/loop-a'],

    // Server error.
    '/server-error' => ['status' => 500, 'type' => 'text/html; charset=utf-8', 'body' => '<html><body><h1>Internal Server Error</h1></body></html>'],

    // A non-HTML resource linked from the home page.
    '/files/brochure.pdf' => ['status' => 200, 'type' => 'application/pdf', 'body' => "%PDF-1.4\n% fixture brochure\n"],
];
