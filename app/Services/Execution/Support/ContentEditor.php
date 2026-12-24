<?php

declare(strict_types=1);

namespace App\Services\Execution\Support;

use App\Services\Execution\SiteException;

/**
 * Small, guarded edits of a page body (raw HTML, including WordPress block comments and shortcodes). Each edit changes exactly one element
 * and nothing else; when the right place is missing or ambiguous it refuses instead of guessing. A null result means "already applied".
 */
final class ContentEditor
{
    /** Text inside these elements is never turned into a link. */
    private const NO_LINK = ['a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'script', 'style', 'code', 'pre', 'button', 'textarea', 'select', 'option', 'label', 'title'];

    public static function guardSize(string $html): void
    {
        $max = (int) config('website_execution.max_content_kb', 512) * 1024;
        if (strlen($html) > $max) {
            throw new SiteException(SiteException::UNSUPPORTED, __('The page body is too large to edit safely (over :n KB).', ['n' => intdiv($max, 1024)]));
        }
    }

    /** @return array{href: string, anchor: string} */
    public static function parseLink(string $proposed): array
    {
        if (! preg_match('~<a\s[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>~is', $proposed, $m)) {
            throw new SiteException(SiteException::INVALID, __('The proposed link must look like <a href="/page">anchor text</a>.'));
        }
        $href = html_entity_decode(trim($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $anchor = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($anchor === '' || ! preg_match('~^(/|https?://)~i', $href)) {
            throw new SiteException(SiteException::INVALID, __('The proposed link needs an address starting with / or https:// and some anchor text.'));
        }

        return ['href' => $href, 'anchor' => $anchor];
    }

    /** Wraps the first plain-text occurrence of the anchor in a link. Null when the page already links to that address. */
    public static function addLink(string $html, string $proposed): ?string
    {
        self::guardSize($html);
        ['href' => $href, 'anchor' => $anchor] = self::parseLink($proposed);
        if (preg_match_all('~<a\s[^>]*href\s*=\s*(["\'])(.*?)\1~is', $html, $links)) {
            foreach ($links[2] as $existing) {
                if (self::samePath(html_entity_decode($existing, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $href)) {
                    return null;
                }
            }
        }

        $needles = array_unique([$anchor, htmlspecialchars($anchor, ENT_NOQUOTES | ENT_HTML5, 'UTF-8')]);
        $parts = self::tokens($html);
        $stack = [];
        preg_match_all('~\[/([a-zA-Z][\w-]*)\]~', $html, $closers);
        $enclosing = array_map('strtolower', $closers[1]);
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '<' || ($part[0] === '[' && preg_match('~^\[/?[a-zA-Z][\w-]*~', $part))) {
                self::track($stack, $part, $enclosing);

                continue;
            }
            if ($stack !== []) {
                continue;
            }
            foreach ($needles as $needle) {
                $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/iu';
                if (preg_match($pattern, $part, $m, PREG_OFFSET_CAPTURE)) {
                    $link = '<a href="'.htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8').'">'.$m[0][0].'</a>';
                    $parts[$i] = substr($part, 0, $m[0][1]).$link.substr($part, $m[0][1] + strlen($m[0][0]));

                    return implode('', $parts);
                }
            }
        }

        throw new SiteException(SiteException::NOT_FOUND, __('The anchor text ":a" was not found as plain text in the page body (text inside links, headings, code and shortcodes is never used).', ['a' => $anchor]));
    }

    /** Sets the alt text of the single image that has no alt attribute. Null when an image already has exactly this alt text. */
    public static function setImageAlt(string $html, string $alt): ?string
    {
        self::guardSize($html);
        $alt = trim($alt);
        preg_match_all('~<img\b[^>]*>~i', $html, $m, PREG_OFFSET_CAPTURE);
        $missing = [];
        foreach ($m[0] as [$tag, $offset]) {
            if (preg_match('~\salt\s*=\s*(["\'])(.*?)\1~is', $tag, $a)) {
                if (html_entity_decode($a[2], ENT_QUOTES | ENT_HTML5, 'UTF-8') === $alt) {
                    return null;
                }

                continue;
            }
            $missing[] = [$tag, $offset];
        }
        if ($missing === []) {
            throw new SiteException(SiteException::NOT_FOUND, __('No image without alt text was found in the page body.'));
        }
        if (count($missing) > 1) {
            throw new SiteException(SiteException::AMBIGUOUS, __('The page body has :n images without alt text, so it is unclear which one this text describes. Apply it by hand.', ['n' => count($missing)]));
        }
        [$tag, $offset] = $missing[0];
        $new = preg_replace('~^<img\b~i', '<img alt="'.htmlspecialchars($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"', $tag, 1);

        return substr($html, 0, $offset).$new.substr($html, $offset + strlen($tag));
    }

    /** Number of <h1> elements in the body. */
    public static function h1Count(string $html): int
    {
        return preg_match_all('~<h1\b[^>]*>.*?</h1>~is', $html);
    }

    /** Replaces the text of the single <h1>. Null when it already reads the new text. */
    public static function replaceH1(string $html, string $text): ?string
    {
        self::guardSize($html);
        $count = preg_match_all('~(<h1\b[^>]*>)(.*?)(</h1>)~is', $html, $m, PREG_OFFSET_CAPTURE);
        if ($count !== 1) {
            throw new SiteException($count === 0 ? SiteException::NOT_FOUND : SiteException::AMBIGUOUS, $count === 0
                ? __('The page body has no H1 heading.')
                : __('The page body has :n H1 headings, so it is unclear which one to change.', ['n' => $count]));
        }
        $inner = $m[2][0][0];
        if (strip_tags($inner) !== $inner) {
            throw new SiteException(SiteException::UNSUPPORTED, __('The H1 heading contains formatting or links; change it by hand so nothing is lost.'));
        }
        if (self::norm(html_entity_decode($inner, ENT_QUOTES | ENT_HTML5, 'UTF-8')) === self::norm($text)) {
            return null;
        }
        $start = $m[2][0][1];

        return substr($html, 0, $start).htmlspecialchars(trim($text), ENT_NOQUOTES | ENT_HTML5, 'UTF-8').substr($html, $start + strlen($inner));
    }

    /** A short excerpt around the first difference of two bodies, for the change log and the preview. */
    public static function excerpt(string $a, string $b, int $radius = 90): string
    {
        $len = min(strlen($a), strlen($b));
        $i = 0;
        while ($i < $len && $a[$i] === $b[$i]) {
            $i++;
        }
        $start = max(0, $i - $radius);
        $out = mb_strcut($a, $start, $radius * 2 + 40, 'UTF-8');

        return ($start > 0 ? '…' : '').$out.(strlen($a) > $start + $radius * 2 + 40 ? '…' : '');
    }

    public static function norm(string $v): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $v)));
    }

    public static function samePath(string $a, string $b): bool
    {
        $p = function (string $u): string {
            $path = preg_match('~^https?://~i', $u) ? (string) (parse_url($u, PHP_URL_PATH) ?: '/') : (string) strtok($u, '?#');

            return rtrim($path, '/') === '' ? '/' : rtrim($path, '/');
        };

        return $p($a) === $p($b);
    }

    /** @return list<string> tags, comments, shortcodes and text, in order (implode gives the input back unchanged) */
    private static function tokens(string $html): array
    {
        return preg_split('~(<!--.*?-->|<[^>]*>|\[/?[a-zA-Z][\w-]*[^\]\n]{0,300}\])~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
    }

    /**
     * @param  list<string>  $stack
     * @param  list<string>  $enclosing  shortcode names that have a closing tag somewhere in the body
     */
    private static function track(array &$stack, string $token, array $enclosing): void
    {
        if (str_starts_with($token, '<!--')) {
            return;
        }
        if ($token[0] === '[') {
            // Enclosing shortcodes ([caption]…[/caption]) are skipped as a whole; self-contained ones are just skipped.
            if (preg_match('~^\[/([a-zA-Z][\w-]*)~', $token, $c)) {
                $at = array_search('['.strtolower($c[1]), $stack, true);
                if ($at !== false) {
                    array_splice($stack, (int) $at);
                }
            } elseif (preg_match('~^\[([a-zA-Z][\w-]*)~', $token, $o) && in_array(strtolower($o[1]), $enclosing, true)) {
                $stack[] = '['.strtolower($o[1]);
            }

            return;
        }
        if (! preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9]*)~', $token, $t)) {
            return;
        }
        $name = strtolower($t[2]);
        if (! in_array($name, self::NO_LINK, true) || str_ends_with(rtrim($token, '> '), '/')) {
            return;
        }
        if ($t[1] === '/') {
            $at = array_search($name, $stack, true);
            if ($at !== false) {
                array_splice($stack, (int) $at);
            }
        } else {
            $stack[] = $name;
        }
    }
}
