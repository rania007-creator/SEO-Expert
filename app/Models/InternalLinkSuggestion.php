<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A proposed internal link from one page to another (guide M8.8). Titles and anchors come from crawled pages: escape them. */
class InternalLinkSuggestion extends Model
{
    public const STATUSES = ['suggested', 'accepted', 'dismissed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['needs_insertion' => 'boolean'];
    }
}
