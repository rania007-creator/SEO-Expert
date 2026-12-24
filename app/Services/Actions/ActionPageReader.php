<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Contracts\HttpFetcher;
use App\Enums\ActionType;
use App\Models\Action;
use App\Services\Crawler\FetchOptions;
use App\Services\Crawler\PageParser;
use App\Services\Crawler\UrlNormalizer;

/** Reads a live page and extracts the value an action type changes. Used by the stale check and by verification. Never throws. */
class ActionPageReader
{
    public function __construct(private HttpFetcher $http, private PageParser $parser) {}

    /**
     * @return array{ok: bool, status: ?int, value: ?string, error: ?string, final_url: ?string, redirected: bool}
     */
    public function read(Action $action, bool $fresh = false): array
    {
        $url = $this->url($action);
        if ($url === null) {
            return ['ok' => false, 'status' => null, 'value' => null, 'error' => 'The page address is unknown.', 'final_url' => null, 'redirected' => false];
        }
        // $fresh (verification after a write): ask caches and CDNs for a fresh copy instead of a stored one.
        $r = $this->http->fetch($url, new FetchOptions(headers: $fresh ? ['Cache-Control' => 'no-cache', 'Pragma' => 'no-cache'] : []));
        if ($r->error !== null || $r->status === null) {
            return ['ok' => false, 'status' => $r->status, 'value' => null, 'error' => $r->errorMessage ?? $r->error ?? 'The website could not be reached.', 'final_url' => $r->finalUrl, 'redirected' => false];
        }
        $page = $r->status >= 200 && $r->status < 300 ? $this->parser->parse($r->body, $r->finalUrl, (string) $action->project->domain) : null;
        $target = (string) $action->effectiveValue();
        $value = match ($action->type) {
            ActionType::MetaTitleUpdate => $page?->title,
            ActionType::MetaDescriptionUpdate => $page?->metaDescription,
            ActionType::HeadingUpdate => $page === null ? null : ($page->h1[0] ?? null),
            ActionType::CanonicalUpdate => $page?->canonicalUrl,
            ActionType::ImageAltUpdate => $page === null ? null : implode(' | ', array_map(fn ($i) => (string) ($i['alt'] ?? ''), (array) $page->images)),
            ActionType::InternalLinkAdd => $page === null ? null : implode(' | ', array_map(fn ($l) => (string) ($l['to_url']), (array) $page->links)),
            default => null,
        };

        return ['ok' => true, 'status' => $r->status, 'value' => $value, 'error' => null, 'final_url' => $r->finalUrl, 'redirected' => $r->redirectPath !== [], 'target' => $target];
    }

    public function url(Action $action): ?string
    {
        $ref = trim((string) $action->target_ref);
        if ($ref === '') {
            return null;
        }
        if (preg_match('~^https?://~i', $ref)) {
            return $ref;
        }

        return UrlNormalizer::resolve($ref, 'https://'.$action->project->domain.'/');
    }
}
