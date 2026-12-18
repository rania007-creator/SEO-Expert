<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A content brief made by the Content Assistant.
 *
 * @property int $id
 * @property int $project_id
 * @property string $type
 * @property string $keyword
 * @property string $source ai | template
 * @property array<string, mixed> $body
 * @property string $status draft | accepted | discarded
 */
class ContentSuggestion extends Model
{
    public const TYPES = ['blog_post', 'guide', 'landing_page', 'comparison', 'faq'];

    public const TONES = ['clear', 'friendly', 'expert', 'concise'];

    public const LENGTHS = ['short', 'medium', 'long'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['body' => 'array'];
    }
}
