<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property array{projects: int|null, pages_per_crawl: int|null, team_members: int|null} $limits null = unlimited
 * @property bool $is_active
 */
class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    public const LIMIT_KEYS = ['projects', 'pages_per_crawl', 'team_members'];

    protected $fillable = ['name', 'slug', 'description', 'limits', 'is_active'];

    protected function casts(): array
    {
        return ['limits' => 'array', 'is_active' => 'boolean'];
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function limit(string $key): ?int
    {
        $value = $this->limits[$key] ?? null;

        return $value === null ? null : (int) $value;
    }
}
