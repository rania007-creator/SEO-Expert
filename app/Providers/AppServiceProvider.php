<?php

namespace App\Providers;

use App\Contracts\HttpFetcher;
use App\Contracts\PageSpeedClient;
use App\Models\User;
use App\Services\Admin\PlatformProblemService;
use App\Services\Admin\SettingsRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\PageSpeed\FakePageSpeedClient;
use App\Services\Audit\PageSpeed\HttpPageSpeedClient;
use App\Services\Audit\PageSpeed\NullPageSpeedClient;
use App\Services\Audit\RuleRegistry;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Crawler\HttpClientFetcher;
use App\Services\Crawler\SsrfGuard;
use App\Support\Clock;
use App\Support\FakeSleeper;
use App\Support\Sleeper;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(SettingsRepository::class);
        $this->registerCrawler();
        $this->registerAudit();
    }

    /** The rule registry is built once from config('seo.rules.registry'); PageSpeed is off unless a key is configured. */
    private function registerAudit(): void
    {
        $this->app->singleton(RuleRegistry::class);

        if ($this->app->environment('testing')) {
            $this->app->singleton(PageSpeedClient::class, fn () => new FakePageSpeedClient);
            $this->app->singleton(FakePageSpeedClient::class, fn ($app) => $app->make(PageSpeedClient::class));

            return;
        }

        $this->app->singleton(PageSpeedClient::class, fn () => (string) config('seo.audit.pagespeed.key') !== '' ? new HttpPageSpeedClient : new NullPageSpeedClient);
    }

    /**
     * The crawler talks to the network only through HttpFetcher. In the testing environment it is bound to an
     * in-memory fake (and DNS is stubbed), so no test can reach the real internet; the sleeper never sleeps.
     */
    private function registerCrawler(): void
    {
        if ($this->app->environment('testing')) {
            $this->app->singleton(SsrfGuard::class, fn () => new SsrfGuard(fn (string $host) => ['93.184.216.34']));
            $this->app->singleton(HttpFetcher::class, fn ($app) => new FakeHttpFetcher($app->make(SsrfGuard::class)));
            $this->app->singleton(FakeHttpFetcher::class, fn ($app) => $app->make(HttpFetcher::class));
            $this->app->singleton(Sleeper::class, FakeSleeper::class);

            return;
        }

        $this->app->singleton(SsrfGuard::class);
        $this->app->singleton(HttpFetcher::class, fn ($app) => new HttpClientFetcher($app->make(SsrfGuard::class)));
    }

    public function boot(): void
    {
        // Owner-supplied text (project names) must render literally in Markdown mail, never as links or images.
        Markdown::withSecuredEncoding();

        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers());

        if (config('seo.crawler.allow_private_hosts') && ! $this->app->environment('testing')) {
            Log::warning('CRAWLER_ALLOW_PRIVATE_HOSTS is enabled: the crawler may request private/internal addresses. Local development only; never enable in production.');
        }

        $this->configureRateLimiters();
        $this->registerAuditListeners();
        $this->registerAdminListeners();
    }

    private function configureRateLimiters(): void
    {
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour(5)->by($request->ip()));

        // Module A1: every /admin route is limited per signed-in administrator.
        RateLimiter::for('admin', fn (Request $request) => Limit::perMinute(120)->by((string) (Auth::id() ?? $request->ip())));
        RateLimiter::for('admin-export', fn (Request $request) => Limit::perMinute(6)->by((string) (Auth::id() ?? $request->ip())));

        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour(20)->by((string) (Auth::id() ?? $request->ip())));
    }

    private function registerAuditListeners(): void
    {
        Event::listen(Registered::class, fn (Registered $e) => app(AuditLogger::class)
            ->logSafely('user.registered', null, [], ['email' => $e->user instanceof User ? $e->user->email : null], actor: $e->user));

        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User) {
                try {
                    $e->user->forceFill(['last_login_at' => Clock::now()])->saveQuietly();
                } catch (\Throwable $ex) {
                    report($ex);
                }
            }
            app(AuditLogger::class)->logSafely('user.login', meta: $e->user instanceof User && $e->user->is_super_admin ? ['super_admin' => true] : [], actor: $e->user);
        });

        Event::listen(Logout::class, fn (Logout $e) => app(AuditLogger::class)
            ->logSafely('user.logout', actor: $e->user));

        Event::listen(PasswordReset::class, fn (PasswordReset $e) => app(AuditLogger::class)
            ->logSafely('user.password_changed', null, [], [], ['via' => 'reset'], actor: $e->user));
    }

    /**
     * Module A1: platform settings are applied when a job or command starts (so a change reaches NEW jobs only),
     * failed jobs and sign-in lockouts become platform problems for the Super Admin.
     */
    private function registerAdminListeners(): void
    {
        Queue::before(fn () => app(SettingsRepository::class)->applyToConfig());
        Event::listen(CommandStarting::class, fn () => app(SettingsRepository::class)->applyToConfig());

        Event::listen(JobFailed::class, function (JobFailed $e) {
            try {
                app(PlatformProblemService::class)->fromFailedJob($e);
            } catch (\Throwable $ex) {
                report($ex); // observing a failure must never cause another one
            }
        });

        Event::listen(Lockout::class, function (Lockout $e) {
            try {
                $email = (string) $e->request->input('email', '');
                if ($email !== '') {
                    app(PlatformProblemService::class)->recordLockedAccount($email);
                }
            } catch (\Throwable $ex) {
                report($ex);
            }
        });
    }
}
