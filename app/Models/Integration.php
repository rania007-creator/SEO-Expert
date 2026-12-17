<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IntegrationProvider;
use App\Enums\IntegrationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A connection of one project to an external service. The Google connection is the Search Console row: it owns the
 * encrypted tokens and the Search Console property; the Analytics property is meta['ga_property'].
 *
 * Credentials are encrypted at rest (cast) and hidden from every serialisation. Never log or render them.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $connected_by
 * @property IntegrationProvider $provider
 * @property IntegrationStatus $status
 * @property string|null $external_account
 * @property string|null $property_identifier
 * @property array{access_token?: string, refresh_token?: string, api_key?: string}|null $credentials
 * @property list<string>|null $scopes
 * @property Carbon|null $token_expires_at
 * @property Carbon|null $connected_at
 * @property Carbon|null $last_synced_at
 * @property Carbon|null $search_synced_through
 * @property Carbon|null $analytics_synced_through
 * @property string|null $last_error
 * @property array<string, mixed>|null $meta
 */
class Integration extends Model
{
    protected $guarded = [];

    /** @var list<string> */
    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'provider' => IntegrationProvider::class,
            'status' => IntegrationStatus::class,
            'credentials' => 'encrypted:array',
            'scopes' => 'array',
            'meta' => 'array',
            'token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'search_synced_through' => 'date',
            'analytics_synced_through' => 'date',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<SyncRun, $this> */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    public function isActive(): bool
    {
        return $this->status === IntegrationStatus::Connected || $this->status === IntegrationStatus::Error;
    }

    /** The chosen Google Analytics 4 property: ['id' => 'properties/123', 'name' => '...'] or null. */
    public function gaProperty(): ?array
    {
        $p = $this->meta['ga_property'] ?? null;

        return is_array($p) && ! empty($p['id']) ? $p : null;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }
}
