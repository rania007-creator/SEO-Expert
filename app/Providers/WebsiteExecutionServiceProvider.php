<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ExecutionContract;
use App\Services\Execution\WebsiteExecutor;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module 10 (website execution). Registered after AppServiceProvider, so the website executor takes Module 9's ExecutionContract slot
 * (Module 9 itself is unchanged). Its routes live in routes/website.php and its settings in config/website_execution.php.
 */
class WebsiteExecutionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ExecutionContract::class, WebsiteExecutor::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/website.php'));
        }
    }
}
