<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Crawler\FakeHttpFetcher;

/**
 * Serves tests/Fixtures/site from the in-memory FakeHttpFetcher, with the same dynamic behaviours as the php -S
 * router (tests/Fixtures/site-behaviours.php). {{BASE}} in the files becomes the project's base URL.
 */
final class FixtureSite
{
    public static function path(string $relative = ''): string
    {
        return dirname(__DIR__).'/Fixtures/'.ltrim($relative, '/');
    }

    /** @return array<string, mixed> ground truth (tests/Fixtures/expected-issues.json) */
    public static function truth(): array
    {
        return json_decode((string) file_get_contents(self::path('expected-issues.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function install(FakeHttpFetcher $fetcher, string $baseUrl): void
    {
        $baseUrl = rtrim($baseUrl, '/');
        $siteDir = self::path('site');

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($siteDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($siteDir) + 1));
            $content = str_replace('{{BASE}}', $baseUrl, (string) file_get_contents($file->getPathname()));
            $type = match (pathinfo($relative, PATHINFO_EXTENSION)) {
                'txt' => 'text/plain; charset=utf-8',
                'xml' => 'application/xml; charset=utf-8',
                default => 'text/html; charset=utf-8',
            };

            $fetcher->addPage($baseUrl.'/'.$relative, $content, 200, ['content-type' => $type]);
            if (str_ends_with($relative, 'index.html')) {
                $fetcher->addPage($baseUrl.'/'.substr($relative, 0, -10), $content, 200, ['content-type' => $type]);
            }
        }

        foreach ((require self::path('site-behaviours.php')) as $path => $b) {
            if (isset($b['location'])) {
                $fetcher->addRedirect($baseUrl.$path, $baseUrl.$b['location'], $b['status']);
            } else {
                $fetcher->addPage($baseUrl.$path, $b['body'] ?? '', $b['status'], ['content-type' => $b['type'] ?? 'text/html; charset=utf-8']);
            }
        }
    }
}
