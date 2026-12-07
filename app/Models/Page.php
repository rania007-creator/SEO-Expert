<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One crawled URL. All text columns hold untrusted data from the crawled site: always escape when rendering.
 *
 * @property int $id
 * @property int $crawl_id
 * @property int $project_id
 * @property string $url
 * @property string $url_hash
 * @property string $normalized_url
 * @property int|null $status_code
 * @property string|null $fetch_error
 * @property bool $blocked_by_robots
 * @property string|null $content_type
 * @property int|null $response_time_ms
 * @property int|null $size_bytes
 * @property int $depth
 * @property list<array{url: string, status: int}>|null $redirect_path
 * @property string|null $final_url
 * @property string|null $title
 * @property string|null $meta_description
 * @property int $h1_count
 * @property list<string>|null $h1
 * @property list<array{level: int, text: string}>|null $headings
 * @property string|null $canonical_url
 * @property string|null $robots_meta
 * @property string|null $x_robots_tag
 * @property bool $is_indexable
 * @property int $word_count
 * @property string|null $content_hash
 * @property string|null $text_excerpt
 * @property list<string>|null $schema_types
 * @property bool $has_viewport
 * @property string|null $lang
 * @property bool $has_open_graph
 * @property bool $in_sitemap
 * @property int $inbound_links
 * @property int $outbound_internal
 * @property int $outbound_external
 * @property bool $is_orphan
 * @property array<string, mixed>|null $page_metrics
 * @property int|null $seo_score
 * @property list<int>|null $shingle_signature
 * @property int|null $readability
 * @property string|null $target_keyword
 * @property string|null $intro_text
 * @property Carbon|null $fetched_at
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'redirect_path' => 'array',
            'h1' => 'array',
            'headings' => 'array',
            'schema_types' => 'array',
            'blocked_by_robots' => 'boolean',
            'is_indexable' => 'boolean',
            'has_viewport' => 'boolean',
            'has_open_graph' => 'boolean',
            'in_sitemap' => 'boolean',
            'is_orphan' => 'boolean',
            'page_metrics' => 'array',
            'shingle_signature' => 'array',
            'fetched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Crawl, $this> */
    public function crawl(): BelongsTo
    {
        return $this->belongsTo(Crawl::class);
    }

    /** @return HasMany<PageLink, $this> */
    public function outboundLinks(): HasMany
    {
        return $this->hasMany(PageLink::class, 'from_page_id');
    }

    /** @return HasMany<PageLink, $this> */
    public function inboundLinkRows(): HasMany
    {
        return $this->hasMany(PageLink::class, 'to_page_id');
    }

    /** @return HasMany<PageImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(PageImage::class);
    }

    /** @return HasMany<Issue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    public function statusClass(): string
    {
        if ($this->status_code === null) {
            return $this->blocked_by_robots ? 'blocked' : 'error';
        }

        return intdiv($this->status_code, 100).'xx';
    }

    public function isHtml(): bool
    {
        return $this->content_type !== null && (str_contains($this->content_type, 'text/html') || str_contains($this->content_type, 'application/xhtml'));
    }

    public function isRedirect(): bool
    {
        return $this->status_code !== null && $this->status_code >= 300 && $this->status_code < 400;
    }
}
