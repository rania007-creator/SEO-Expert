<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminSetupToken;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** First-start setup of a Super Admin created without a usable password: signed, expiring, single-use, hashed token. */
class SetupLinkService
{
    public function __construct(private AuditLogger $audit) {}

    public function issue(User $user): string
    {
        $plain = Str::random(64);
        $expires = Clock::now()->addHours((int) config('seo.admin.setup_link_hours', 24));

        DB::transaction(function () use ($user, $plain, $expires) {
            // A new link replaces every older unused one.
            AdminSetupToken::query()->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => Clock::now()]);
            AdminSetupToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $plain), 'expires_at' => $expires]);
        });

        return URL::temporarySignedRoute('admin.setup.show', $expires, ['token' => $plain]);
    }

    public function find(string $plain): ?AdminSetupToken
    {
        $token = AdminSetupToken::query()->where('token_hash', hash('sha256', $plain))->first();

        return $token && $token->used_at === null && $token->expires_at->isFuture() ? $token : null;
    }

    /** Sets the password and burns the token. Returns false when the link is invalid, expired or already used. */
    public function complete(string $plain, string $password): bool
    {
        return DB::transaction(function () use ($plain, $password) {
            $token = AdminSetupToken::query()->where('token_hash', hash('sha256', $plain))->lockForUpdate()->first();
            if (! $token || $token->used_at !== null || $token->expires_at->isPast()) {
                return false;
            }
            $user = User::query()->whereKey($token->user_id)->where('is_super_admin', true)->first();
            if ($user === null) {
                return false;
            }

            $user->forceFill(['password' => Hash::make($password), 'email_verified_at' => $user->email_verified_at ?? Clock::now()])->save();
            $token->forceFill(['used_at' => Clock::now()])->save();
            $this->audit->log('admin.setup_link_used', null, [], [], ['super_admin' => true], $user, $user);

            return true;
        });
    }
}
