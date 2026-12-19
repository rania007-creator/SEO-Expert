<?php

declare(strict_types=1);

namespace App\Services\Execution\Adapters;

use App\Enums\ActionType;
use App\Models\Action;
use App\Services\Execution\ConnectionResult;
use App\Services\Execution\PlannedChange;
use App\Services\Execution\SiteException;
use App\Services\Execution\Support\ContentEditor;

/**
 * WordPress through its REST API, logged in with an Application Password (HTTP Basic). Supported: meta title, meta description and canonical
 * (Yoast SEO or Rank Math, through the SEO Expert helper plugin in docs/wordpress, which also checks the old value on the server), H1 (in the
 * body, or the post title when the body has none), image alt text and internal links in the body, slug, and page delete = move to the trash.
 * Redirects and full content rewrites are not applied on WordPress.
 */
class WordPressAdapter extends AbstractSiteAdapter
{
    public const PROVIDER = 'wordpress';

    private const SEO_FIELDS = [
        'meta_title_update' => 'title', 'meta_description_update' => 'description', 'canonical_update' => 'canonical',
    ];

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function testConnection(): ConnectionResult
    {
        try {
            $index = $this->index();
            $namespaces = array_map('strval', (array) ($index['namespaces'] ?? []));
            if (! in_array('wp/v2', $namespaces, true)) {
                return new ConnectionResult(false, __('The WordPress REST API (wp/v2) is not available on this website.'), [], [__('Check that the REST API is not switched off by a security plugin.')]);
            }
            $me = $this->api('GET', '/wp/v2/users/me', ['context' => 'edit']);
        } catch (SiteException $e) {
            return new ConnectionResult(false, $e->getMessage(), [], $this->hintsFor($e));
        }
        $caps = (array) ($me['capabilities'] ?? []);
        $canEdit = ! empty($caps['edit_pages']) || ! empty($caps['edit_posts']);
        $canDelete = ! empty($caps['delete_pages']) || ! empty($caps['delete_posts']);
        $plugin = match (true) {
            in_array('yoast/v1', $namespaces, true) => 'yoast',
            in_array('rankmath/v1', $namespaces, true) => 'rankmath',
            in_array('aioseo/v1', $namespaces, true) => 'aioseo',
            default => 'none',
        };
        $details = [
            'site_name' => mb_substr((string) ($index['name'] ?? ''), 0, 120), 'user' => mb_substr((string) ($me['name'] ?? ''), 0, 120),
            'plugin' => $plugin, 'helper' => in_array('seo-expert/v1', $namespaces, true), 'can_edit' => $canEdit, 'can_delete' => $canDelete,
            'rest' => $this->meta['rest'] ?? 'pretty',
        ];
        $hints = [];
        if (! $details['helper']) {
            $hints[] = __('Install the SEO Expert helper plugin (docs/wordpress/seo-expert-helper.php) to change meta titles, meta descriptions and canonical addresses.');
        }
        if ($plugin === 'aioseo') {
            $hints[] = __('All in One SEO was found: its meta fields are not supported. Meta titles and descriptions stay manual.');
        } elseif ($plugin === 'none') {
            $hints[] = __('No supported SEO plugin (Yoast SEO or Rank Math) was found, so meta titles and descriptions cannot be changed.');
        }
        if (! $canEdit) {
            return new ConnectionResult(false, __('The WordPress user cannot edit pages or posts.'), $details, [__('Use a user with the Editor or Administrator role.')]);
        }
        $this->meta = $details + $this->meta;
        $details['supported'] = array_values(array_map(fn (ActionType $t) => $t->value, array_filter(ActionType::cases(), fn (ActionType $t) => $this->unsupportedReason($t) === null)));

        return new ConnectionResult(true, __('Connected to :s.', ['s' => $details['site_name'] ?: __('your WordPress website')]), $details, $hints);
    }

    public function unsupportedReason(ActionType $type): ?string
    {
        if (empty($this->meta['can_edit'])) {
            return __('The connected WordPress user cannot edit pages.');
        }

        return match ($type) {
            ActionType::ManualTask => __('Manual tasks are done by hand.'),
            ActionType::ContentUpdate => __('Full content rewrites are not applied automatically on WordPress. Apply them by hand.'),
            ActionType::RedirectCreate => __('WordPress has no redirect API. Add the redirect by hand or with a redirect plugin.'),
            ActionType::MetaTitleUpdate, ActionType::MetaDescriptionUpdate, ActionType::CanonicalUpdate => match (true) {
                empty($this->meta['helper']) => __('Install the SEO Expert helper plugin to change this field.'),
                ! in_array($this->meta['plugin'] ?? 'none', ['yoast', 'rankmath'], true) => __('This field can be changed with Yoast SEO or Rank Math only.'),
                default => null,
            },
            ActionType::PageDelete => empty($this->meta['can_delete']) ? __('The connected WordPress user cannot delete pages.') : null,
            default => null,
        };
    }

    public function plan(Action $action): PlannedChange
    {
        $reason = $this->unsupportedReason($action->type);
        if ($reason !== null) {
            throw new SiteException(SiteException::UNSUPPORTED, $reason);
        }
        $url = $this->pageUrl($action);
        [$type, $item] = $this->find($url);
        $resource = ['type' => $type, 'id' => (int) $item['id'], 'url' => $url];

        if (isset(self::SEO_FIELDS[$action->type->value])) {
            $key = self::SEO_FIELDS[$action->type->value];
            $before = $this->seoValue($item, $key);
            $after = $this->proposed($action);

            return new PlannedChange($resource, 'seo.'.$key, $before, $after, $before, $after);
        }

        $body = (string) ($item['content']['raw'] ?? '');
        switch ($action->type) {
            case ActionType::HeadingUpdate:
                if (ContentEditor::h1Count($body) === 0) {
                    return $this->titleAsHeading($action, $resource, (string) ($item['title']['raw'] ?? ''));
                }
                // An H1 in the body: edit that heading.
                // no break
            case ActionType::ImageAltUpdate:
            case ActionType::InternalLinkAdd:
                [$after, $shownBefore, $shownAfter] = $this->editBody($action, $body);

                return new PlannedChange($resource, 'content', $body, $after, $shownBefore, $shownAfter);
            case ActionType::UrlSlugChange:
                $before = (string) ($item['slug'] ?? '');
                $after = $this->slug($action);

                return new PlannedChange($resource, 'slug', $before, $after, $before, $after);
            case ActionType::PageDelete:
                $before = (string) ($item['status'] ?? 'publish');

                return new PlannedChange($resource, 'status', $before, 'trash', $before, 'trash');
            default:
                throw new SiteException(SiteException::UNSUPPORTED, __('This change cannot be applied on WordPress.'));
        }
    }

    public function read(PlannedChange $change): ?string
    {
        $item = $this->api('GET', '/wp/v2/'.$change->resource['type'].'/'.$change->resource['id'], ['context' => 'edit']);

        return match (true) {
            str_starts_with($change->field, 'seo.') => $this->seoValue($item, substr($change->field, 4)),
            $change->field === 'content' => (string) ($item['content']['raw'] ?? ''),
            $change->field === 'title' => (string) ($item['title']['raw'] ?? ''),
            default => isset($item[$change->field]) ? (string) $item[$change->field] : null,
        };
    }

    public function write(PlannedChange $change, ?string $value, ?string $expected): void
    {
        $route = '/wp/v2/'.$change->resource['type'].'/'.$change->resource['id'];
        if (str_starts_with($change->field, 'seo.')) {
            // The helper plugin compares the expected value on the server and answers 409 when it differs.
            $this->api('POST', $route, [], ['seo_expert' => ['field' => substr($change->field, 4), 'value' => (string) $value, 'expected' => (string) $expected]]);

            return;
        }
        if ($this->read($change) !== $expected) {
            throw new SiteException(SiteException::CONFLICT, __('The page changed on the website in the meantime, so nothing was written.'));
        }
        if ($change->field === 'status' && $value === 'trash') {
            $this->api('DELETE', $route);   // without force=true WordPress moves the page to the trash; it is never deleted permanently

            return;
        }
        $this->api('POST', $route, [], [$change->field => (string) $value]);
    }

    /** @return array<mixed> */
    private function index(): array
    {
        try {
            return $this->api('GET', '/');
        } catch (SiteException $e) {
            if (! in_array($e->kind, [SiteException::NOT_FOUND, SiteException::INVALID], true) || ($this->meta['rest'] ?? 'pretty') === 'plain') {
                throw $e;
            }
            $this->meta['rest'] = 'plain';   // permalinks off: /?rest_route=/ instead of /wp-json/

            return $this->api('GET', '/');
        }
    }

    /**
     * @param  array<string, scalar>  $query
     * @param  array<string, mixed>|null  $json
     * @return array<mixed>
     */
    private function api(string $method, string $route, array $query = [], ?array $json = null): array
    {
        return ($this->meta['rest'] ?? 'pretty') === 'plain'
            ? $this->http->send($method, '/', ['rest_route' => $route] + $query, $json)
            : $this->http->send($method, '/wp-json'.($route === '/' ? '/' : $route), $query, $json);
    }

    /** @return array{0: string, 1: array<string, mixed>} post type route ("pages" or "posts") and the item */
    private function find(string $url): array
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '') {
            throw new SiteException(SiteException::UNSUPPORTED, __('The home page cannot be matched to one WordPress page safely. Apply this change by hand.'));
        }
        $segments = explode('/', $path);
        $slug = mb_strtolower(rawurldecode((string) end($segments)));
        $found = [];
        foreach (['pages', 'posts'] as $type) {
            foreach ($this->api('GET', '/wp/v2/'.$type, ['slug' => $slug, 'context' => 'edit', 'per_page' => 20]) as $item) {
                if (is_array($item) && isset($item['id']) && ContentEditor::samePath((string) ($item['link'] ?? ''), $url)) {
                    $found[] = [$type, $item];
                }
            }
        }
        if ($found === []) {
            throw new SiteException(SiteException::NOT_FOUND, __('No WordPress page or post was found at :u.', ['u' => $url]));
        }
        if (count($found) > 1) {
            throw new SiteException(SiteException::AMBIGUOUS, __('More than one WordPress page matches :u, so nothing is changed.', ['u' => $url]));
        }

        return $found[0];
    }

    /** @param array<string, mixed> $item */
    private function seoValue(array $item, string $key): string
    {
        if (! isset($item['seo_expert']) || ! is_array($item['seo_expert'])) {
            throw new SiteException(SiteException::UNSUPPORTED, __('The SEO Expert helper plugin does not answer for this page. Check that it is installed as a must-use plugin.'));
        }

        return (string) ($item['seo_expert'][$key] ?? '');
    }

    /** @param array{type: string, id: int|string, url: string} $resource */
    private function titleAsHeading(Action $action, array $resource, string $title): PlannedChange
    {
        $new = $this->proposed($action);
        if (ContentEditor::norm($title) === ContentEditor::norm($new)) {
            return new PlannedChange($resource, 'title', $title, $title, $title, $title);
        }
        // Without an H1 in the body, themes show the post title as the H1. Change it only when it is the H1 the action was approved against.
        if (! $action->current_known || ContentEditor::norm($title) !== ContentEditor::norm((string) $action->current_value)) {
            throw new SiteException(SiteException::AMBIGUOUS, __('The H1 is not in the page body and the post title differs from the H1 seen on the page. Change it by hand.'));
        }

        return new PlannedChange($resource, 'title', $title, $new, $title, $new);
    }

    /** @return list<string> */
    private function hintsFor(SiteException $e): array
    {
        return match ($e->kind) {
            SiteException::AUTH => [__('Create an Application Password under Users → Profile → Application Passwords and paste it here (spaces are fine).')],
            SiteException::FORBIDDEN => [__('A security plugin may block the REST API, or the user lacks permissions.')],
            SiteException::INVALID, SiteException::NOT_FOUND => [__('Check the website address and that the REST API is reachable at /wp-json/.')],
            default => [__('Try again in a few minutes.')],
        };
    }
}
