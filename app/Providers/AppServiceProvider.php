<?php

namespace App\Providers;

use App\Contracts\ExecutionContract;
use App\Contracts\GoogleAnalytics;
use App\Contracts\GoogleSearchConsole;
use App\Contracts\HttpFetcher;
use App\Contracts\LlmClient;
use App\Contracts\PageSpeedClient;
use App\Contracts\RecommendationActionLookup;
use App\Models\User;
use App\Services\Actions\PendingIntegrationExecutor;
use App\Services\Admin\PlatformProblemService;
use App\Services\Admin\SettingsRepository;
use App\Services\Ai\AnthropicClient;
use App\Services\Ai\FakeLlmClient;
use App\Services\Ai\OpenAiCompatibleClient;
use App\Services\Ai\UnconfiguredLlmClient;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\PageSpeed\FakePageSpeedClient;
use App\Services\Audit\PageSpeed\HttpPageSpeedClient;
use App\Services\Audit\PageSpeed\NullPageSpeedClient;
use App\Services\Audit\RuleRegistry;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Crawler\HttpClientFetcher;
use App\Services\Crawler\SsrfGuard;
use App\Services\Google\FakeAnalytics;
use App\Services\Google\FakeSearchConsole;
use App\Services\Google\HttpAnalyticsClient;
use App\Services\Google\HttpSearchConsoleClient;
use App\Services\Google\TokenManager;
use App\Services\Keywords\Providers\KeywordProviderManager;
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
        // Module 8 shows the action made from a recommendation without touching the execution layer: Module 9 answers this read-only question.
        $this->app->bind(RecommendationActionLookup::class, \App\Services\Actions\RecommendationActionLookup::class);
        // Module 9: until Module 10 provides website adapters, nothing can be applied to a website (tests rebind this to a fake executor).
        $this->app->singleton(ExecutionContract::class, PendingIntegrationExecutor::class);
        $this->registerAudit();
        $this->registerGoogle();
        // Module 6: one manager per request/process; tests set `->fake` so no keyword-data provider can reach the network.
        $this->app->singleton(KeywordProviderManager::class);
    }

    /** Module 5: Google clients talk to the network only through these contracts; tests get in-memory fakes (no network). */
    private function registerGoogle(): void
    {
        $this->app->singleton(TokenManager::class);
        if ($this->app->environment('testing')) {
            $this->app->singleton(GoogleSearchConsole::class, fn () => new FakeSearchConsole);
            $this->app->singleton(FakeSearchConsole::class, fn ($app) => $app->make(GoogleSearchConsole::class));
            $this->app->singleton(GoogleAnalytics::class, fn () => new FakeAnalytics);
            $this->app->singleton(FakeAnalytics::class, fn ($app) => $app->make(GoogleAnalytics::class));

            return;
        }

        $this->app->bind(GoogleSearchConsole::class, HttpSearchConsoleClient::class);
        $this->app->bind(GoogleAnalytics::class, HttpAnalyticsClient::class);
    }

    /** The rule registry is built once from config('seo.rules.registry'); PageSpeed is off unless a key is configured. */
    private function registerAudit(): void
    {
        $this->app->singleton(RuleRegistry::class);

        // Module 8: the language-model client is chosen by LLM_DRIVER (or the administrator's override) each time it is resolved. Tests get the fake;
        // "fake" outside the testing environment is not a real provider, so it is treated as "not configured" and the rule-based fallback is used.
        if ($this->app->environment('testing')) {
            $this->app->singleton(LlmClient::class, fn () => new FakeLlmClient);
            $this->app->singleton(FakeLlmClient::class, fn ($app) => $app->make(LlmClient::class));
        } else {
            $this->app->bind(LlmClient::class, fn ($app) => match ((string) config('seo.ai.driver')) {
                'openai' => $app->make(OpenAiCompatibleClient::class),
                'anthropic' => $app->make(AnthropicClient::class),
                default => new UnconfiguredLlmClient,
            });
        }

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

        // Module 5: "Sync now" is limited per user and project. The route parameter is still the raw id here (throttling runs before route binding).
        RateLimiter::for('google-sync', function (Request $request) {
            $project = $request->route('project');

            return Limit::perMinutes(10, 3)->by('google-sync:'.(Auth::id() ?? $request->ip()).':'.(is_object($project) ? $project->getKey() : $project));
        });

        // Module 6: one bucket per user, project and route (a shared unnamed bucket would let one busy endpoint block the others).
        RateLimiter::for('keywords', function (Request $request) {
            $name = (string) $request->route()?->getName();
            $limits = ['keywords.export' => 30, 'keywords.export.pdf' => 10, 'keywords.store' => 60, 'keywords.import' => 20, 'keywords.refresh' => 5, 'keywords.provider' => 10, 'keywords.provider.refresh' => 5, 'keywords.related' => 60, 'keywords.update' => 120];
            $project = $request->route('project');

            return Limit::perMinute($limits[$name] ?? 120)->by($name.':'.(Auth::id() ?? $request->ip()).':'.(is_object($project) ? $project->getKey() : $project));
        });

        // Module 7: one bucket per user, project and route; refreshes (they start crawls) are limited hardest.
        RateLimiter::for('competitors', function (Request $request) {
            $name = (string) $request->route()?->getName();
            $limits = ['competitors.store' => 20, 'competitors.refresh' => 5, 'competitors.refresh.one' => 10, 'competitors.suggestions.accept' => 20, 'competitors.export' => 30, 'competitors.update' => 60];
            $project = $request->route('project');

            return Limit::perMinute($limits[$name] ?? 120)->by($name.':'.(Auth::id() ?? $request->ip()).':'.(is_object($project) ? $project->getKey() : $project));
        });

        // Module 8: AI actions are limited per user, project and route (guide M8.6: 10 generations a minute).
        RateLimiter::for('ai', function (Request $request) {
            $name = (string) $request->route()?->getName();
            $limits = ['recommendations.generate' => 10, 'recommendations.content' => 10, 'recommendations.export' => 30];
            $project = $request->route('project');

            return Limit::perMinute($limits[$name] ?? 120)->by($name.':'.(Auth::id() ?? $request->ip()).':'.(is_object($project) ? $project->getKey() : $project));
        });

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
