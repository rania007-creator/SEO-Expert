<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\SearchIntent;

/**
 * Checks what the model answered (guide §6.8 and M8.4): valid JSON, exact keys, enums, every number and URL traceable to the supplied facts,
 * length limits, plain text. Each method returns the cleaned data and a list of machine-readable errors; with errors the caller retries
 * (the errors go into the next prompt) and finally falls back to rule-based advice. Extra keys are ignored.
 */
final class ResponseValidator
{
    private const TLDS = 'com|net|org|io|co|uk|de|fr|es|it|nl|us|ca|au|in|pk|ae|info|biz|app|dev|shop|store|online|site|edu|gov';

    /** Decodes the answer, tolerating a Markdown code fence or text around the JSON object. @return array<string, mixed>|null */
    public function decode(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)```/is', $text, $m)) {
            $text = trim($m[1]);
        }
        $data = json_decode($text, true);
        if (! is_array($data) && ($a = strpos($text, '{')) !== false && ($b = strrpos($text, '}')) !== false && $b > $a) {
            $data = json_decode(substr($text, $a, $b - $a + 1), true);
        }

        return is_array($data) && ! array_is_list($data) ? $data : null;
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @param  array<string, mixed>  $facts
     * @param  list<string>  $allowedActions
     * @return array{data: array<string, mixed>, errors: list<string>}
     */
    public function recommendation(?array $json, array $facts, array $allowedActions): array
    {
        if ($json === null) {
            return ['data' => [], 'errors' => ['The answer was not a valid JSON object.']];
        }
        $e = [];
        $blob = $this->blob($facts);
        $d = [];
        foreach (['problem' => 700, 'impact' => 700, 'recommendation' => 900] as $k => $max) {
            $d[$k] = $this->text($json[$k] ?? null, $max, $k, $e);
        }
        $steps = $json['steps'] ?? null;
        $d['steps'] = [];
        if (! is_array($steps) || $steps === [] || ! array_is_list($steps)) {
            $e[] = 'steps must be a non-empty list of strings.';
        } else {
            foreach (array_slice($steps, 0, 8) as $s) {
                $d['steps'][] = $this->text($s, 400, 'steps', $e);
            }
        }
        $d['evidence'] = [];
        $evidence = $json['evidence'] ?? null;
        if (! is_array($evidence) || $evidence === [] || ! array_is_list($evidence)) {
            $e[] = 'evidence must be a non-empty list of {type, ref, value}.';
        } else {
            foreach (array_slice($evidence, 0, 8) as $i => $item) {
                if (! is_array($item) || ! in_array($item['type'] ?? null, ['rule', 'metric', 'page_fact'], true) || ! is_string($item['ref'] ?? null) || ! is_scalar($item['value'] ?? null)) {
                    $e[] = 'evidence['.$i.'] needs type (rule|metric|page_fact), ref and value.';

                    continue;
                }
                $value = trim(strip_tags((string) $item['value']));
                if ($value === '' || ! $this->inFacts($value, $blob)) {
                    $e[] = 'evidence['.$i.'] value "'.mb_substr($value, 0, 60).'" does not match the supplied facts.';

                    continue;
                }
                $d['evidence'][] = ['type' => $item['type'], 'ref' => mb_substr(strip_tags($item['ref']), 0, 80), 'value' => mb_substr($value, 0, 200)];
            }
            if ($d['evidence'] === [] && $e === []) {
                $e[] = 'evidence has no usable item.';
            }
        }
        foreach ([
            'risk' => ['low', 'high'], 'automation_level' => ['manual', 'assisted', 'auto_executable'],
            'priority' => ['critical', 'high', 'medium', 'low'], 'difficulty' => ['easy', 'medium', 'hard'],
        ] as $k => $allowed) {
            if (! in_array($json[$k] ?? null, $allowed, true)) {
                $e[] = $k.' must be one of: '.implode(', ', $allowed).'.';
            } else {
                $d[$k] = $json[$k];
            }
        }
        $c = $json['confidence'] ?? null;
        if (! is_numeric($c)) {
            $e[] = 'confidence must be a number between 0 and 1.';
        } else {
            $d['confidence'] = max(0.0, min(1.0, (float) $c));
        }
        $action = $json['action_type'] ?? null;
        if ($action !== null && (! is_string($action) || ! in_array($action, $allowedActions, true))) {
            $e[] = 'action_type must be null or one of: '.implode(', ', $allowedActions).'.';
            $action = null;
        }
        $d['action_type'] = $action;
        $sv = $json['suggested_value'] ?? null;
        $d['suggested_value'] = null;
        if (is_string($sv) && trim($sv) !== '') {
            $sv = trim(strip_tags($sv));
            $max = $this->valueLimit($action);
            if (mb_strlen($sv) > $max) {
                $e[] = 'suggested_value is '.mb_strlen($sv).' characters; the limit for '.($action ?? 'this advice').' is '.$max.'.';
            } else {
                $d['suggested_value'] = $sv;
            }
        }
        $intent = $json['search_intent'] ?? null;
        $d['search_intent'] = is_string($intent) && SearchIntent::tryFrom($intent) !== null ? $intent : null;

        // No invented URLs or numbers anywhere in the prose.
        $prose = implode(' ', array_merge([$d['problem'], $d['impact'], $d['recommendation'], (string) ($d['suggested_value'] ?? '')], $d['steps']));
        array_push($e, ...$this->foreign($prose, $blob, true));

        return ['data' => $d, 'errors' => array_values(array_unique($e))];
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @param  array<string, mixed>  $facts
     * @param  list<array{url: string, title: string}>  $linkPool
     * @return array{data: array<string, mixed>, errors: list<string>}
     */
    public function brief(?array $json, array $facts, string $keyword, array $linkPool): array
    {
        if ($json === null) {
            return ['data' => [], 'errors' => ['The answer was not a valid JSON object.']];
        }
        $e = [];
        $blob = $this->blob($facts);
        $d = ['title' => $this->text($json['title'] ?? null, 200, 'title', $e), 'meta' => $this->text($json['meta'] ?? null, 400, 'meta', $e), 'h1' => $this->text($json['h1'] ?? null, 200, 'h1', $e)];
        if (mb_strlen($d['title']) > 60) {
            $e[] = 'title is '.mb_strlen($d['title']).' characters; it must be 60 or fewer.';
        }
        if ($d['title'] !== '' && ! $this->hasKeyword($d['title'], $keyword)) {
            $e[] = 'title must contain the keyword "'.$keyword.'".';
        }
        $m = mb_strlen($d['meta']);
        if ($d['meta'] !== '' && ($m < 70 || $m > 160)) {
            $e[] = 'meta is '.$m.' characters; it must be 70 to 160.';
        }
        $d['outline'] = [];
        $outline = $json['outline'] ?? null;
        if (! is_array($outline) || count($outline) < 3 || ! array_is_list($outline)) {
            $e[] = 'outline must be a list of at least 3 sections {h2, points}.';
        } else {
            foreach (array_slice($outline, 0, 10) as $i => $s) {
                $h2 = is_array($s) ? $this->text($s['h2'] ?? null, 160, 'outline['.$i.'].h2', $e) : '';
                $pts = [];
                foreach (array_slice(is_array($s['points'] ?? null) ? $s['points'] : [], 0, 6) as $p) {
                    $pts[] = $this->text($p, 240, 'outline['.$i.'].points', $e);
                }
                if ($h2 !== '' && $pts !== []) {
                    $d['outline'][] = ['h2' => $h2, 'points' => $pts];
                } else {
                    $e[] = 'outline['.$i.'] needs an h2 and at least one point.';
                }
            }
        }
        $d['faqs'] = [];
        $faqs = $json['faqs'] ?? null;
        if (! is_array($faqs) || count($faqs) < 3 || ! array_is_list($faqs)) {
            $e[] = 'faqs must be a list of at least 3 questions.';
        } else {
            foreach (array_slice($faqs, 0, 8) as $q) {
                $d['faqs'][] = $this->text($q, 200, 'faqs', $e);
            }
        }
        $allowed = array_column($linkPool, 'title', 'url');
        $d['links'] = [];
        foreach (array_slice(is_array($json['links'] ?? null) ? $json['links'] : [], 0, 6) as $l) {
            $url = is_array($l) ? (string) ($l['url'] ?? '') : '';
            if (! isset($allowed[$url])) {
                $e[] = 'links may only use urls from link_candidates; "'.mb_substr($url, 0, 80).'" is not one.';

                continue;
            }
            $d['links'][] = ['url' => $url, 'title' => $allowed[$url]];
        }
        $prose = $d['title'].' '.$d['meta'].' '.$d['h1'].' '.implode(' ', array_column($d['outline'], 'h2')).' '.implode(' ', array_merge(...array_column($d['outline'], 'points') ?: [[]])).' '.implode(' ', $d['faqs']);
        array_push($e, ...$this->foreign($prose, $blob, false));

        return ['data' => $d, 'errors' => array_values(array_unique($e))];
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @param  list<string>  $keywords  the keywords that were sent
     * @return array<string, array{intent: string, confidence: int, reason: string}> keyword (lower-case) => label; unknown or invalid items are left out
     */
    public function intents(?array $json, array $keywords): array
    {
        $known = [];
        foreach ($keywords as $k) {
            $known[mb_strtolower(trim($k))] = true;
        }
        $out = [];
        foreach (is_array($json['labels'] ?? null) ? $json['labels'] : [] as $item) {
            if (! is_array($item) || ! is_string($item['keyword'] ?? null) || ! is_string($item['intent'] ?? null)) {
                continue;
            }
            $key = mb_strtolower(trim($item['keyword']));
            if (! isset($known[$key]) || SearchIntent::tryFrom($item['intent']) === null || ! is_numeric($item['confidence'] ?? null)) {
                continue;
            }
            $c = (float) $item['confidence'];
            $out[$key] = ['intent' => $item['intent'], 'confidence' => (int) round(max(0.0, min(1.0, $c > 1 ? $c / 100 : $c)) * 100), 'reason' => mb_substr(trim(strip_tags((string) ($item['reason'] ?? ''))), 0, 240)];
        }

        return $out;
    }

    /** @param list<string> $e */
    private function text(mixed $v, int $max, string $name, array &$e): string
    {
        if (! is_string($v) || trim($v) === '') {
            $e[] = $name.' must be a non-empty string.';

            return '';
        }
        $v = trim((string) preg_replace('/\s+/u', ' ', strip_tags($v)));
        if (mb_strlen($v) > $max) {
            $e[] = $name.' is too long ('.mb_strlen($v).' characters, limit '.$max.').';
        }

        return $v;
    }

    private function hasKeyword(string $text, string $keyword): bool
    {
        $words = array_filter(preg_split('/\s+/u', mb_strtolower($keyword)) ?: []);
        $t = mb_strtolower($text);
        foreach ($words as $w) {
            if (! str_contains($t, $w)) {
                return false;
            }
        }

        return $words !== [];
    }

    private function valueLimit(?string $action): int
    {
        return match ($action) {
            'meta_title_update' => 60, 'meta_description_update' => 160, 'image_alt_update' => 125, 'heading_update' => 70, default => 300,
        };
    }

    /** @param array<string, mixed> $facts */
    private function blob(array $facts): string
    {
        $parts = [];
        array_walk_recursive($facts, function ($v) use (&$parts) {
            if (is_scalar($v) && $v !== '') {
                $parts[] = (string) $v;
            }
        });

        return mb_strtolower(implode("\n", $parts));
    }

    private function inFacts(string $value, string $blob): bool
    {
        $v = mb_strtolower($value);
        if (str_contains($blob, $v)) {
            return true;
        }
        if (is_numeric(str_replace([',', '%'], '', $v))) {
            return in_array(ltrim(str_replace([',', '%'], '', $v), '+'), $this->numbers($blob), true);
        }

        return false;
    }

    /** @return list<string> */
    private function numbers(string $text): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/', $text, $m);

        return array_values(array_unique(array_map(fn ($n) => str_replace(',', '', $n), $m[0])));
    }

    /**
     * Numbers and URLs in the prose that are not in the facts. Small whole numbers (up to 10) are allowed (steps, counts of steps).
     *
     * @return list<string>
     */
    private function foreign(string $prose, string $blob, bool $checkAllNumbers): array
    {
        $e = [];
        $known = $this->numbers($blob);
        // Length guidelines ("120 to 155 characters", "300 words") are advice, not statistics from the site: they are not checked.
        $prose = (string) preg_replace('/\d+(?:\s*(?:to|-|–|and)\s*\d+)?\s*(?:characters?|chars|words?|px|pixels?)/iu', ' ', $prose);
        foreach ($this->numbers(mb_strtolower($prose)) as $n) {
            $isSmall = ctype_digit($n) && (int) $n <= 10;
            $risky = $checkAllNumbers || str_contains($n, '.') || strlen($n) >= 3 || str_contains($prose, $n.'%');
            if (! $isSmall && $risky && ! in_array($n, $known, true)) {
                $e[] = 'The number '.$n.' does not appear in the supplied facts.';
            }
        }
        preg_match_all('~https?://[^\s"\'<>)]+|\b(?:[a-z0-9-]+\.)+(?:'.self::TLDS.')\b(?:/[^\s"\'<>)]*)?~i', $prose, $m);
        foreach ($m[0] as $u) {
            $u = rtrim(mb_strtolower($u), '.,;:');
            $host = (string) (parse_url(str_contains($u, '://') ? $u : 'https://'.$u, PHP_URL_HOST) ?: $u);
            if (! str_contains($blob, $u) && ! str_contains($blob, $host)) {
                $e[] = 'The address '.mb_substr($u, 0, 80).' does not appear in the supplied facts.';
            }
        }

        return $e;
    }
}
