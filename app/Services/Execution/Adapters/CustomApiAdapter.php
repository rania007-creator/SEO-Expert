<?php

declare(strict_types=1);

namespace App\Services\Execution\Adapters;

use App\Enums\ActionType;
use App\Models\Action;
use App\Services\Execution\ConnectionResult;
use App\Services\Execution\PlannedChange;
use App\Services\Execution\SiteException;

/**
 * The documented custom website API (docs/CUSTOM_API.md, version 1): GET /info, GET /resource?url=, PUT /resource (with expected_old_value),
 * DELETE /resource?url= (unpublish only, never a permanent delete), GET|POST|DELETE /redirects. Bearer token, optional HMAC request signature.
 */
class CustomApiAdapter extends AbstractSiteAdapter
{
    public const PROVIDER = 'custom_api';

    private const FIELDS = [
        'meta_title_update' => 'title', 'meta_description_update' => 'meta_description', 'canonical_update' => 'canonical', 'heading_update' => 'h1',
        'url_slug_change' => 'slug', 'image_alt_update' => 'content', 'internal_link_add' => 'content', 'content_update' => 'content', 'page_delete' => 'status',
    ];

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function testConnection(): ConnectionResult
    {
        try {
            $info = $this->http->get('/info');
        } catch (SiteException $e) {
            return new ConnectionResult(false, $e->getMessage(), [], [$e->kind === SiteException::AUTH
                ? __('Check the token: the website must accept "Authorization: Bearer <token>".')
                : __('Check the API address: GET <address>/info must answer as described in docs/CUSTOM_API.md.')]);
        }
        if ((string) ($info['version'] ?? '') !== '1') {
            return new ConnectionResult(false, __('The website API reports an unsupported version. Version 1 is expected.'), [], [__('See docs/CUSTOM_API.md.')]);
        }
        $fields = array_values(array_intersect(array_map('strval', (array) ($info['fields'] ?? [])), ['title', 'meta_description', 'canonical', 'h1', 'slug', 'content', 'status']));
        $this->meta = ['site_name' => mb_substr((string) ($info['name'] ?? ''), 0, 120), 'fields' => $fields, 'redirects' => (bool) ($info['redirects'] ?? false)];
        $details = $this->meta + ['supported' => array_values(array_map(fn (ActionType $t) => $t->value, array_filter(ActionType::cases(), fn (ActionType $t) => $this->unsupportedReason($t) === null)))];

        return new ConnectionResult(true, __('Connected to :s.', ['s' => $this->meta['site_name'] ?: __('your website API')]), $details, $fields === [] ? [__('The API lists no fields, so no change can be applied.')] : []);
    }

    public function unsupportedReason(ActionType $type): ?string
    {
        if ($type === ActionType::ManualTask) {
            return __('Manual tasks are done by hand.');
        }
        if ($type === ActionType::RedirectCreate) {
            return empty($this->meta['redirects']) ? __('The website API does not offer redirects.') : null;
        }
        $field = self::FIELDS[$type->value];   // every other type has a field (manual tasks and redirects are handled above)

        return in_array($field, (array) ($this->meta['fields'] ?? []), true) ? null : __('The website API does not offer the ":f" field.', ['f' => $field]);
    }

    public function plan(Action $action): PlannedChange
    {
        $reason = $this->unsupportedReason($action->type);
        if ($reason !== null) {
            throw new SiteException(SiteException::UNSUPPORTED, $reason);
        }
        $url = $this->pageUrl($action);
        if ($action->type === ActionType::RedirectCreate) {
            $before = $this->redirectTarget($url);
            $after = $this->proposed($action);

            return new PlannedChange(['type' => 'redirect', 'id' => $url, 'url' => $url], 'redirect', $before, $after, (string) ($before ?? __('(no redirect)')), $after);
        }

        $resource = $this->http->get('/resource', ['url' => $url]);
        $field = self::FIELDS[$action->type->value];
        $before = $this->fieldOf($resource, $field);
        $ref = ['type' => 'resource', 'id' => (string) ($resource['id'] ?? $url), 'url' => $url];

        return match ($action->type) {
            ActionType::ImageAltUpdate, ActionType::InternalLinkAdd => new PlannedChange($ref, 'content', $before, ...$this->editBody($action, $before)),
            ActionType::ContentUpdate => new PlannedChange($ref, 'content', $before, $this->proposed($action), mb_substr($before, 0, 300), mb_substr($this->proposed($action), 0, 300)),
            ActionType::UrlSlugChange => new PlannedChange($ref, 'slug', $before, $this->slug($action), $before, $this->slug($action)),
            ActionType::PageDelete => new PlannedChange($ref, 'status', $before, 'unpublished', $before, 'unpublished'),
            default => new PlannedChange($ref, $field, $before, $this->proposed($action), $before, $this->proposed($action)),
        };
    }

    public function read(PlannedChange $change): ?string
    {
        if ($change->field === 'redirect') {
            return $this->redirectTarget($change->resource['url']);
        }

        return $this->fieldOf($this->http->get('/resource', ['url' => $change->resource['url']]), $change->field);
    }

    public function write(PlannedChange $change, ?string $value, ?string $expected): void
    {
        $url = $change->resource['url'];
        match (true) {
            $change->field === 'redirect' && $value === null => $this->http->send('DELETE', '/redirects', ['from' => $url, 'expected_old_value' => (string) $expected]),
            $change->field === 'redirect' => $this->http->send('POST', '/redirects', [], ['from' => $url, 'to' => $value, 'status' => 301, 'expected_old_value' => $expected]),
            $change->field === 'status' && $value === 'unpublished' => $this->http->send('DELETE', '/resource', ['url' => $url, 'expected_old_value' => (string) $expected]),
            default => $this->http->send('PUT', '/resource', [], ['url' => $url, 'field' => $change->field, 'value' => $value, 'expected_old_value' => $expected]),
        };
    }

    private function redirectTarget(string $url): ?string
    {
        try {
            $r = $this->http->get('/redirects', ['from' => $url]);
        } catch (SiteException $e) {
            if ($e->kind === SiteException::NOT_FOUND) {
                return null;
            }
            throw $e;
        }

        return isset($r['to']) ? (string) $r['to'] : null;
    }

    /** @param array<mixed> $resource */
    private function fieldOf(array $resource, string $field): string
    {
        $fields = (array) ($resource['fields'] ?? []);
        if (! array_key_exists($field, $fields)) {
            throw new SiteException(SiteException::INVALID, __('The website API did not return the ":f" field for this page.', ['f' => $field]));
        }

        return (string) $fields[$field];
    }
}
