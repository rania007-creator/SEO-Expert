<?php

declare(strict_types=1);

namespace App\Services\Audit\PageSpeed;

use App\Contracts\PageSpeedClient;

/** Bound in the testing environment: never calls Google. Tests switch it on and set the answers. */
class FakePageSpeedClient implements PageSpeedClient
{
    public bool $enabled = false;

    /** @var array<string, array<string, mixed>|null> url => answer; a missing url answers with */
    public array $answers = [];

    /** @var array<string, mixed>|null */
    public ?array $default = ['performance_score' => 87, 'lcp_ms' => 2100, 'cls' => 0.04, 'fcp_ms' => 1200, 'tbt_ms' => 150, 'strategy' => 'mobile'];

    /** @var list<string> */
    public array $requested = [];

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function analyze(string $url, string $strategy = 'mobile'): ?array
    {
        $this->requested[] = $url;

        return array_key_exists($url, $this->answers) ? $this->answers[$url] : $this->default;
    }
}
