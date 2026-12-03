<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $page_id
 * @property string $src
 * @property string|null $alt
 * @property bool $has_alt
 * @property int|null $width
 * @property int|null $height
 */
class PageImage extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['has_alt' => 'boolean'];
    }
}
