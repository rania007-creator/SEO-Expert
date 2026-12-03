<?php

declare(strict_types=1);

namespace App\Services\Crawler;

/**
 * robots.txt parser (guide M2.5): user-agent groups (most specific agent first, then "*"), Allow/Disallow with
 * longest-match precedence (Allow wins a tie), "*" and "$" wildcards, Crawl-delay and Sitemap lines.
 * Malformed lines are ignored. A missing file means "allow everything".
 */
final class RobotsTxt
{
    /** @var list<array{type: 'allow'|'disallow', pattern: string, regex: string}> */
    private array $rules = [];

    private ?float $crawlDelay = null;

    /** @var list<string> */
    private array $sitemaps = [];

    /** @var list<string> */
    public array $warnings = [];

    private function __construct() {}

    public static function allowAll(?string $warning = null): self
    {
        $robots = new self;
        if ($warning !== null) {
            $robots->warnings[] = $warning;
        }

        return $robots;
    }

    /** @param  string  $agent  our product token, e.g. "SEOExpertBot" (version and URL parts are stripped) */
    public static function parse(string $content, string $agent = 'SEOExpertBot'): self
    {
        $robots = new self;
        $agent = strtolower(trim(explode('/', trim(explode('(', $agent)[0]))[0]));

        // Strip a UTF-8 BOM, then walk the lines building groups of consecutive User-agent lines + their rules.
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $groups = [];
        $current = null;
        $lastWasAgent = false;

        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'sitemap') {
                if ($value !== '') {
                    $robots->sitemaps[] = $value;
                }

                continue;
            }

            if ($field === 'user-agent') {
                if (! $lastWasAgent || $current === null) {
                    $groups[] = ['agents' => [], 'rules' => [], 'delay' => null];
                    $current = array_key_last($groups);
                }
                $groups[$current]['agents'][] = strtolower($value);
                $lastWasAgent = true;

                continue;
            }
            $lastWasAgent = false;

            if ($current === null) {
                continue;
            }
            if ($field === 'allow' || $field === 'disallow') {
                // "Disallow:" with an empty value allows everything: it simply adds no rule.
                if ($value !== '') {
                    $groups[$current]['rules'][] = ['type' => $field, 'pattern' => $value];
                }
            } elseif ($field === 'crawl-delay' && is_numeric($value) && (float) $value >= 0) {
                $groups[$current]['delay'] = (float) $value;
            }
        }

        $group = self::selectGroup($groups, $agent);
        if ($group !== null) {
            foreach ($group['rules'] as $rule) {
                $robots->rules[] = $rule + ['regex' => self::compile($rule['pattern'])];
            }
            $robots->crawlDelay = $group['delay'];
        }

        return $robots;
    }

    /**
     * @param  list<array{agents: list<string>, rules: list<array{type: string, pattern: string}>, delay: float|null}>  $groups
     * @return array{agents: list<string>, rules: list<array{type: string, pattern: string}>, delay: float|null}|null
     */
    private static function selectGroup(array $groups, string $agent): ?array
    {
        $best = null;
        $bestLength = -1;
        $star = null;
        foreach ($groups as $group) {
            foreach ($group['agents'] as $name) {
                if ($name === '*') {
                    $star ??= $group;
                } elseif ($name !== '' && str_contains($agent, $name) && strlen($name) > $bestLength) {
                    $best = $group;
                    $bestLength = strlen($name);
                }
            }
        }

        return $best ?? $star;
    }

    private static function compile(string $pattern): string
    {
        $anchored = str_ends_with($pattern, '$');
        if ($anchored) {
            $pattern = substr($pattern, 0, -1);
        }
        $regex = str_replace('\*', '.*', preg_quote($pattern, '#'));

        return '#^'.$regex.($anchored ? '$' : '').'#s';
    }

    /** @param  string  $pathAndQuery  e.g. "/blog/post?page=2" */
    public function isAllowed(string $pathAndQuery): bool
    {
        if ($pathAndQuery === '' || $pathAndQuery[0] !== '/') {
            $pathAndQuery = '/'.$pathAndQuery;
        }

        $bestLength = -1;
        $allowed = true;
        foreach ($this->rules as $rule) {
            if (! preg_match($rule['regex'], $pathAndQuery)) {
                continue;
            }
            $length = strlen($rule['pattern']);
            if ($length > $bestLength || ($length === $bestLength && $rule['type'] === 'allow')) {
                $bestLength = $length;
                $allowed = $rule['type'] === 'allow';
            }
        }

        return $allowed;
    }

    public function isUrlAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return true;
        }

        return $this->isAllowed(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }

    public function crawlDelay(): ?float
    {
        return $this->crawlDelay;
    }

    /** @return list<string> */
    public function sitemaps(): array
    {
        return array_values(array_unique($this->sitemaps));
    }
}
