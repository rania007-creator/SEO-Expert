<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlatformProblemStatus;
use App\Enums\PlatformProblemType;
use Database\Factories\PlatformProblemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property PlatformProblemType $type
 * @property PlatformProblemStatus $status
 * @property int|null $project_id
 * @property int|null $user_id
 * @property string|null $source_ref
 * @property string $title
 * @property array<string, mixed>|null $details
 * @property string $fingerprint
 * @property int $occurrences
 * @property string|null $last_action_error
 */
class PlatformProblem extends Model
{
    /** @use HasFactory<PlatformProblemFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => PlatformProblemType::class,
            'status' => PlatformProblemStatus::class,
            'details' => 'array',
            'first_detected_at' => 'datetime',
            'last_detected_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** @var array<string, list<string>> allowed status transitions: open -> waiting <-> open -> resolved (final) */
    public const TRANSITIONS = [
        'open' => ['waiting', 'resolved'],
        'waiting' => ['open', 'resolved'],
        'resolved' => [],
    ];

    public function canMoveTo(PlatformProblemStatus $to): bool
    {
        return in_array($to->value, self::TRANSITIONS[$this->status->value], true);
    }
}
