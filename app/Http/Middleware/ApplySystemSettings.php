<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Admin\SettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Copies the platform settings overrides into config for this request (jobs and commands do the same when they start). */
class ApplySystemSettings
{
    public function handle(Request $request, Closure $next): Response
    {
        app(SettingsRepository::class)->applyToConfig();

        return $next($request);
    }
}
