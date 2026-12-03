<?php

/**
 * Router for the seeded-problem test website (guide section 6.7). Manual QA only:
 *   php -S 127.0.0.1:8081 -t tests/Fixtures/site tests/Fixtures/router.php
 * The app needs CRAWLER_ALLOW_PRIVATE_HOSTS=true and CRAWLER_EXTRA_PORTS=8081 (local .env only).
 */
$siteDir = realpath(__DIR__.'/site');
$behaviours = require __DIR__.'/site-behaviours.php';
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$base = 'http://'.($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8081');

if (isset($behaviours[$path])) {
    $b = $behaviours[$path];
    http_response_code($b['status']);
    if (isset($b['location'])) {
        header('Location: '.$b['location']);
    }
    header('Content-Type: '.($b['type'] ?? 'text/html; charset=utf-8'));
    echo $b['body'] ?? '';

    return true;
}

$relative = ltrim($path, '/');
if ($relative === '' || str_ends_with($path, '/')) {
    $relative .= 'index.html';
}
$file = realpath($siteDir.DIRECTORY_SEPARATOR.$relative);

// Never serve anything outside the site directory (path traversal).
if ($file === false || ! str_starts_with($file, $siteDir.DIRECTORY_SEPARATOR) || ! is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<html><head><title>Not Found</title></head><body><h1>404 Not Found</h1></body></html>';

    return true;
}

$types = ['html' => 'text/html; charset=utf-8', 'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml; charset=utf-8'];
header('Content-Type: '.($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
echo str_replace('{{BASE}}', $base, (string) file_get_contents($file));

return true;
