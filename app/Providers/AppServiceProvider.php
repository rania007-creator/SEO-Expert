<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLogger::class);
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers());

        $this->configureRateLimiters();
        $this->registerAuditListeners();
    }

    private function configureRateLimiters(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour(5)->by($request->ip()));

        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour(20)->by((string) (Auth::id() ?? $request->ip())));
    }

    private function registerAuditListeners(): void
    {
        Event::listen(Registered::class, fn (Registered $e) => app(AuditLogger::class)
            ->log('user.registered', null, [], ['email' => $e->user instanceof User ? $e->user->email : null], actor: $e->user));

        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User) {
                $e->user->forceFill(['last_login_at' => Clock::now()])->saveQuietly();
            }
            app(AuditLogger::class)->log('user.login', actor: $e->user);
        });

        Event::listen(Logout::class, fn (Logout $e) => app(AuditLogger::class)
            ->log('user.logout', actor: $e->user));

        Event::listen(PasswordReset::class, fn (PasswordReset $e) => app(AuditLogger::class)
            ->log('user.password_changed', null, [], [], ['via' => 'reset'], actor: $e->user));
    }
}
