<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $crawl_id
 * @property string $url
 * @property string $url_hash
 * @property string|null $lastmod
 * @property int|null $page_id
 * @property bool $crawled
 * @property bool $has_error
 */
class SitemapEntry extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['crawled' => 'boolean', 'has_error' => 'boolean'];
    }
}
