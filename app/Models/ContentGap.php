<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A topic competitors cover and the project does not (or covers weakly). Module 8 turns these into briefs.
 *
 * @property int $id
 * @property int $project_id
 * @property string $topic
 * @property string $topic_hash
 * @property string|null $intent
 * @property string|null $cluster
 * @property list<int> $competitor_ids
 * @property int $related_pages
 * @property string $content_type
 * @property string $action
 * @property float $similarity
 * @property string|null $our_page
 * @property string $title
 * @property string $slug
 * @property list<string>|null $missing
 * @property int $score
 * @property string $status
 * @property Carbon|null $detected_at
 */
class ContentGap extends Model
{
    public const ACTIONS = ['create_new', 'improve_existing', 'expand_subtopics', 'refresh', 'supporting'];

    public const TYPES = ['blog_post', 'landing_page', 'comparison', 'guide', 'faq', 'category_page'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['competitor_ids' => 'array', 'missing' => 'array', 'similarity' => 'float', 'detected_at' => 'datetime'];
    }
}
