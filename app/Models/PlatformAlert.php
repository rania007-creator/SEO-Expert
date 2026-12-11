<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlatformAlertType;
use Database\Factories\PlatformAlertFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property PlatformAlertType $type
 * @property string $severity
 * @property string $title
 * @property string $message
 * @property array<string, mixed>|null $data
 * @property string $fingerprint
 * @property string $status open|acknowledged|resolved
 * @property int $occurrences
 * @property Carbon $first_triggered_at
 * @property Carbon $last_triggered_at
 */
class PlatformAlert extends Model
{
    /** @use HasFactory<PlatformAlertFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => PlatformAlertType::class,
            'data' => 'array',
            'first_triggered_at' => 'datetime',
            'last_triggered_at' => 'datetime',
        ];
    }
}
