<?php

declare(strict_types=1);

namespace App\Services\Execution\Adapters;

use App\Enums\ActionType;
use App\Models\Action;
use App\Services\Crawler\UrlNormalizer;
use App\Services\Execution\Contracts\SiteAdapter;
use App\Services\Execution\SiteException;
use App\Services\Execution\Support\ContentEditor;
use App\Services\Execution\Support\SiteHttp;

/** What both adapters share: the page address of an action, guarded body edits and slugs. */
abstract class AbstractSiteAdapter implements SiteAdapter
{
    /** @param array<string, mixed> $meta what the last connection test found (stored on the integration, no secrets) */
    public function __construct(protected SiteHttp $http, protected array $meta = []) {}

    public function requestLog(): array
    {
        return $this->http->log();
    }

    protected function pageUrl(Action $action): string
    {
        $ref = trim((string) $action->target_ref);
        if ($ref === '') {
            throw new SiteException(SiteException::INVALID, __('This action has no page address.'));
        }

        $url = preg_match('~^https?://~i', $ref) ? $ref : UrlNormalizer::resolve($ref, 'https://'.$action->project->domain.'/');
        if ($url === null) {
            throw new SiteException(SiteException::INVALID, __('The page address of this action is not valid.'));
        }

        return $url;
    }

    protected function proposed(Action $action): string
    {
        $v = trim((string) $action->effectiveValue());
        if ($v === '' && $action->type !== ActionType::PageDelete) {
            throw new SiteException(SiteException::INVALID, __('The approved value is empty.'));
        }

        return $v;
    }

    /**
     * Image alt text, internal link or H1 inside a page body.
     *
     * @return array{0: string, 1: string, 2: string} after, display before, display after
     */
    protected function editBody(Action $action, string $body): array
    {
        $new = match ($action->type) {
            ActionType::ImageAltUpdate => ContentEditor::setImageAlt($body, $this->proposed($action)),
            ActionType::InternalLinkAdd => ContentEditor::addLink($body, $this->proposed($action)),
            ActionType::HeadingUpdate => ContentEditor::replaceH1($body, $this->proposed($action)),
            default => throw new SiteException(SiteException::UNSUPPORTED, __('This change is not a body edit.')),
        };
        if ($new === null) {
            $shown = ContentEditor::excerpt($body, $body);

            return [$body, $shown, $shown];
        }

        return [$new, ContentEditor::excerpt($body, $new), ContentEditor::excerpt($new, $body)];
    }

    /** The last path segment of the proposed address, as a clean slug. */
    protected function slug(Action $action): string
    {
        $path = (string) (parse_url($this->proposed($action), PHP_URL_PATH) ?? '');
        $segments = array_values(array_filter(explode('/', $path), fn ($s) => $s !== ''));
        $slug = trim((string) preg_replace('~[^a-z0-9-]+~', '-', mb_strtolower(rawurldecode((string) end($segments)))), '-');
        if ($slug === '') {
            throw new SiteException(SiteException::INVALID, __('The new address has no usable last part (letters, digits and dashes).'));
        }

        return $slug;
    }
}
