<?php

use App\Http\Middleware\ApplySystemSettings;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureProjectMember;
use App\Http\Middleware\EnsureProjectVerified;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\SetCurrentProject;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'project.member' => EnsureProjectMember::class,
            'project.verified' => EnsureProjectVerified::class,
            'project.current' => SetCurrentProject::class,
            'super_admin' => EnsureSuperAdmin::class,
            'account.active' => EnsureAccountActive::class,
        ]);
        $middleware->appendToGroup('web', [
            ApplySystemSettings::class,
            EnsureAccountActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
