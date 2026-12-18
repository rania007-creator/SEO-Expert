<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One piece of SEO advice (guide M8.1). A suggestion only: nothing here changes a website. Text may contain AI output and text
 * taken from crawled pages, so views must escape it.
 *
 * @property int $id
 * @property int $project_id
 * @property string $subject_hash
 * @property string $category
 * @property string $source
 * @property string $origin ai | rule_fallback
 * @property string $title
 * @property string|null $url
 * @property string $problem
 * @property string $why
 * @property list<string> $steps
 * @property list<string> $evidence
 * @property string $priority
 * @property string $impact
 * @property string $effort
 * @property int $confidence
 * @property string $status
 * @property array{recommendation: string|null, steps: list<string>}|null $advice_original the system-written advice, kept the first time a person edits it
 * @property int|null $edited_by
 * @property Carbon|null $edited_at
 */
class Recommendation extends Model
{
    public const STATUSES = ['new', 'accepted', 'done', 'dismissed'];

    public const CATEGORIES = ['technical', 'onpage', 'content', 'links', 'keywords'];

    public const SOURCES = ['audit', 'onpage', 'keyword_gap', 'content_gap', 'search_console'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['steps' => 'array', 'evidence' => 'array', 'validation_errors' => 'array', 'advice_original' => 'array', 'edited_at' => 'datetime'];
    }
}
