<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $crawl_id
 * @property int $from_page_id
 * @property string $to_url
 * @property string $to_url_hash
 * @property int|null $to_page_id
 * @property bool $is_internal
 * @property string|null $anchor_text
 * @property string|null $rel
 * @property bool $is_nofollow
 */
class PageLink extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean', 'is_nofollow' => 'boolean'];
    }

    /** @return BelongsTo<Page, $this> */
    public function fromPage(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'from_page_id');
    }

    /** @return BelongsTo<Page, $this> */
    public function toPage(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'to_page_id');
    }
}
