<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\VerificationMethod;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * @property int $id
 * @property int $owner_id
 * @property string $name
 * @property string $domain
 * @property string $base_url
 * @property BusinessType $business_type
 * @property string|null $industry
 * @property string|null $country
 * @property string $language
 * @property string $verification_token
 * @property VerificationMethod|null $verification_method
 * @property Carbon|null $verified_at
 * @property Carbon|null $deactivated_at set by a platform administrator; blocks crawls
 * @property string|null $verified_domain
 * @property Carbon|null $verification_checked_at
 * @property ProjectStatus $status
 * @property array<string, mixed>|null $settings
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /** owner_id, verification_*, status are never mass-assigned from requests. */
    protected $fillable = [
        'name', 'domain', 'base_url', 'business_type', 'industry', 'country', 'language', 'settings',
    ];

    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'verification_method' => VerificationMethod::class,
            'status' => ProjectStatus::class,
            'verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'verification_checked_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // verified_domain carries the unique index that lets a domain be verified by one project only.
        static::saving(function (Project $project) {
            $project->verified_domain = $project->verified_at !== null && $project->status === ProjectStatus::Active
                ? $project->domain
                : null;
        });
    }

    /** @return HasMany<Crawl, $this> */
    public function crawls(): HasMany
    {
        return $this->hasMany(Crawl::class);
    }

    /** @return HasMany<Issue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /** Audit thresholds this project overrides (guide M3.9); the rest comes from config('seo.rules.thresholds'). */
    public function auditThresholds(): array
    {
        return (array) ($this->settings['audit_thresholds'] ?? []);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsToMany<User, $this, ProjectUser, 'pivot'> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_users')
            ->using(ProjectUser::class)
            ->withPivot(['role', 'invited_by'])
            ->withTimestamps();
    }

    /** @return HasMany<ProjectUser, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(ProjectUser::class);
    }

    /** @return HasMany<ProjectInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(ProjectInvitation::class);
    }

    /** Auto re-crawl cadence chosen in the project settings: off | weekly | monthly. */
    public function autoRecrawl(): string
    {
        $value = $this->settings['auto_recrawl'] ?? 'off';

        return in_array($value, ['weekly', 'monthly'], true) ? $value : 'off';
    }

    /** @return HasMany<Keyword, $this> Module 6; also the parent relation that scope-binds the {keyword} route parameter. */
    public function keywords(): HasMany
    {
        return $this->hasMany(Keyword::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null && $this->status === ProjectStatus::Active;
    }

    /** Only projects the user is a member of. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('memberships', fn (Builder $q) => $q->where('user_id', $user->getKey()));
    }

    public function roleFor(User $user): ?Role
    {
        $role = $this->memberships()->where('user_id', $user->getKey())->value('role');

        return $role instanceof Role ? $role : ($role ? Role::from($role) : null);
    }

    /**
     * Route-model binding limited to the authenticated user's projects:
     * non-members get 404 so the existence of a project is not leaked.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $user = Auth::user();
        if (! $user) {
            return null;
        }

        return $this->newQuery()->visibleTo($user)->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
}
