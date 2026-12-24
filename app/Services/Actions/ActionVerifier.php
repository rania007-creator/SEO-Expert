<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Enums\ActionType;
use App\Models\Action;

/**
 * Re-fetches the live page after an execution and checks that the change is really there (guide R11 f). Three outcomes: `verified` (the page shows
 * the new value), `failed` (the page answers but does not show it) and `inconclusive` (the site is unreachable or this type cannot be checked from
 * the outside). It never reports success it did not observe.
 */
class ActionVerifier
{
    public function __construct(private ActionPageReader $reader) {}

    /** @return array{status: string, note: string} */
    public function verify(Action $action): array
    {
        $r = $this->reader->read($action, true);   // a fresh copy: a cached page must not hide (or fake) the change
        if (! $r['ok']) {
            return ['status' => 'inconclusive', 'note' => __('The website could not be checked: :why', ['why' => (string) $r['error']])];
        }
        $want = trim((string) $action->effectiveValue());
        $status = (int) $r['status'];

        switch ($action->type) {
            case ActionType::PageDelete:
                return in_array($status, [404, 410], true) ? $this->ok(__('The page now answers :s.', ['s' => $status])) : $this->bad(__('The page still answers :s.', ['s' => $status]));
            case ActionType::RedirectCreate:
                $to = $this->path($want);

                return ($r['redirected'] && $this->path((string) $r['final_url']) === $to) ? $this->ok(__('The old address now redirects to :to.', ['to' => $to])) : $this->bad(__('The old address does not redirect to :to.', ['to' => $to]));
            case ActionType::UrlSlugChange:
                return ['status' => 'inconclusive', 'note' => __('The new address cannot be confirmed automatically yet.')];
            case ActionType::ContentUpdate:
            case ActionType::ManualTask:
                return ['status' => 'inconclusive', 'note' => __('This kind of change cannot be confirmed automatically yet. The page answers :s.', ['s' => $status])];
        }
        if ($status < 200 || $status >= 300) {
            return ['status' => 'inconclusive', 'note' => __('The page answers :s, so the change could not be read.', ['s' => $status])];
        }
        $live = (string) ($r['value'] ?? '');

        return match ($action->type) {
            ActionType::CanonicalUpdate => $this->path($live) === $this->path($want) && $live !== '' ? $this->ok(__('The canonical address is now :v.', ['v' => $live])) : $this->bad(__('The page still shows :v.', ['v' => $live === '' ? __('no canonical address') : $live])),
            ActionType::ImageAltUpdate => str_contains($live, $want) ? $this->ok(__('The new alt text is on the page.')) : $this->bad(__('The new alt text was not found on the page.')),
            ActionType::InternalLinkAdd => $this->hasLink($live, $want) ? $this->ok(__('The new link is on the page.')) : $this->bad(__('The new link was not found on the page.')),
            default => $this->norm($live) === $this->norm($want) ? $this->ok(__('The live page shows the new value.')) : $this->bad(__('The live page still shows: :v', ['v' => $live === '' ? __('(empty)') : mb_substr($live, 0, 120)])),
        };
    }

    private function hasLink(string $links, string $proposed): bool
    {
        if (! preg_match('~href\s*=\s*["\']?([^"\'\s>]+)~i', $proposed, $m)) {
            return false;
        }
        foreach (explode(' | ', $links) as $l) {
            if ($l !== '' && $this->path($l) === $this->path($m[1])) {
                return true;
            }
        }

        return false;
    }

    /** Whitespace, HTML entities and case do not count as a difference (Module 11 compare-normalizer). */
    public function norm(string $v): string
    {
        $v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_strtolower(trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $v)));
    }

    private function path(string $url): string
    {
        $u = trim($url);
        $p = preg_match('~^https?://~i', $u) ? (string) (parse_url($u, PHP_URL_PATH) ?: '/') : (string) strtok($u, '?#');

        return rtrim($p, '/') === '' ? '/' : rtrim($p, '/');
    }

    /** @return array{status: string, note: string} */
    private function ok(string $note): array
    {
        return ['status' => 'verified', 'note' => $note];
    }

    /** @return array{status: string, note: string} */
    private function bad(string $note): array
    {
        return ['status' => 'failed', 'note' => $note];
    }
}
