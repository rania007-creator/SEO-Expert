<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property bool $is_super_admin
 * @property string $timezone
 * @property Carbon|null $last_login_at
 * @property Carbon|null $suspended_at
 * @property string $approval_status pending|approved|rejected
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** A new account is approved unless the registration form says otherwise (Module A1 approval workflow). */
    protected $attributes = ['approval_status' => 'approved'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'timezone',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'last_login_at' => 'datetime',
            'suspended_at' => 'datetime',
            'approval_decided_at' => 'datetime',
        ];
    }

    /**
     * Email delivery is not connected, so a self-registered account could never click a verification link. A Super Admin's
     * approval of the registration (decided_by is set) is the platform's own check of the person, so it satisfies the
     * `verified` requirement. Pending and rejected accounts are never approved, so they gain nothing from this.
     */
    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null
            || ($this->approval_status === 'approved' && $this->approval_decided_by !== null);
    }


    /** @return BelongsToMany<Project, $this, ProjectUser, 'pivot'> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_users')
            ->using(ProjectUser::class)
            ->withPivot(['role', 'invited_by'])
            ->withTimestamps();
    }

    /** @return HasMany<Project, $this> */
    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** Module A1: a deactivated account cannot sign in and its sessions are ended. */
    /** Registration approval (Module A1): only approved accounts may sign in. */
    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    /** Platform status shown to the Super Admin: pending, rejected, inactive (deactivated) or active. */
    public function platformStatus(): string
    {
        return match (true) {
            $this->approval_status === 'pending' => 'pending',
            $this->approval_status === 'rejected' => 'rejected',
            $this->suspended_at !== null => 'inactive',
            default => 'active',
        };
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }
}
