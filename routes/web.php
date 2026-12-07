<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Audit\AuditController;
use App\Http\Controllers\Audit\AuditExportController;
use App\Http\Controllers\Audit\AuditSettingsController;
use App\Http\Controllers\Audit\IssueController;
use App\Http\Controllers\Audit\OnPageController;
use App\Http\Controllers\Audit\OnPageExportController;
use App\Http\Controllers\Crawls\CrawlController;
use App\Http\Controllers\Crawls\CrawlExportController;
use App\Http\Controllers\Crawls\CrawlPdfExportController;
use App\Http\Controllers\Crawls\PageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Projects\InvitationController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\TeamController;
use App\Http\Controllers\Projects\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // The dashboard is the project list until Module 12 adds the real dashboard.
    Route::get('/dashboard', [ProjectController::class, 'index'])->name('dashboard');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');

    Route::get('/team', [TeamController::class, 'overview'])->name('team.index');
    Route::get('/crawls', [CrawlController::class, 'overview'])->name('crawls.overview');

    // Every route below is project-scoped: membership is enforced by scoped route binding + middleware.
    Route::prefix('/projects/{project}')->middleware(['project.member', 'project.current'])->group(function () {
        Route::get('/', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('/settings', [ProjectController::class, 'edit'])->name('projects.edit');
        Route::patch('/settings', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('/', [ProjectController::class, 'destroy'])->name('projects.destroy');

        Route::get('/team', [TeamController::class, 'index'])->name('projects.team');
        Route::post('/team/invitations', [TeamController::class, 'invite'])
            ->middleware('throttle:invitations')->name('projects.team.invite');
        Route::post('/team/invitations/{invitation}/resend', [TeamController::class, 'resend'])
            ->middleware('throttle:invitations')->name('projects.team.resend');
        Route::delete('/team/invitations/{invitation}', [TeamController::class, 'revoke'])->name('projects.team.revoke');
        Route::patch('/team/members/{member}', [TeamController::class, 'updateRole'])->name('projects.team.role');
        Route::delete('/team/members/{member}', [TeamController::class, 'remove'])->name('projects.team.remove');
        Route::post('/leave', [TeamController::class, 'leave'])->name('projects.leave');

        // Module 2: website verification (owner) and crawler (run/cancel: owner + SEO manager; view: every member).
        Route::post('/verify', [VerificationController::class, 'verify'])->middleware('throttle:20,1')->name('projects.verify');

        Route::scopeBindings()->group(function () {
            Route::get('/crawls', [CrawlController::class, 'index'])->name('crawls.index');
            Route::post('/crawls', [CrawlController::class, 'store'])->middleware('project.verified')->name('crawls.store');
            Route::get('/crawls/{crawl}', [CrawlController::class, 'show'])->middleware('project.verified')->name('crawls.show');
            Route::get('/crawls/{crawl}/progress', [CrawlController::class, 'progress'])->middleware('project.verified')->name('crawls.progress');
            Route::post('/crawls/{crawl}/cancel', [CrawlController::class, 'cancel'])->name('crawls.cancel');
            Route::get('/crawls/{crawl}/export', CrawlExportController::class)->middleware('project.verified')->name('crawls.export');
            Route::get('/crawls/{crawl}/export/pdf', CrawlPdfExportController::class)->middleware('project.verified')->name('crawls.export.pdf');
            Route::get('/crawls/{crawl}/pages/{page}', [PageController::class, 'show'])->middleware('project.verified')->name('crawls.pages.show');

            // Module 3: technical audit. Read: every member; ignore/reopen/re-run/settings: owner + SEO manager.
            Route::middleware('project.verified')->prefix('/audit')->group(function () {
                Route::get('/', [AuditController::class, 'overview'])->name('audit.overview');
                Route::get('/issues', [IssueController::class, 'index'])->name('audit.issues');
                Route::get('/issues/export', AuditExportController::class)->name('audit.export');
                Route::get('/issues/type/{rule}', [IssueController::class, 'rule'])->where('rule', '[A-Z0-9_]+')->name('audit.rule');
                Route::post('/issues/type/{rule}/bulk', [IssueController::class, 'bulk'])->where('rule', '[A-Z0-9_]+')->name('audit.rule.bulk');
                Route::post('/issues/{issue}/ignore', [IssueController::class, 'ignore'])->name('audit.issues.ignore');
                Route::post('/issues/{issue}/reopen', [IssueController::class, 'reopen'])->name('audit.issues.reopen');
                Route::get('/settings', [AuditSettingsController::class, 'edit'])->name('audit.settings');
                Route::patch('/settings', [AuditSettingsController::class, 'update'])->name('audit.settings.update');
                // Module 4: on-page and content analysis. Read: every member; target keyword of a page: owner, SEO manager, editor.
                Route::get('/onpage', [OnPageController::class, 'index'])->name('onpage.index');
                Route::get('/onpage/export', OnPageExportController::class)->name('onpage.export');
                Route::get('/crawls/{crawl}/onpage/{page}', [OnPageController::class, 'show'])->name('onpage.show');
                Route::patch('/crawls/{crawl}/onpage/{page}/keyword', [OnPageController::class, 'keyword'])->name('onpage.keyword');
                Route::patch('/keywords', [AuditSettingsController::class, 'keywords'])->name('audit.keywords.update');
                Route::post('/notifications/dismiss', [AuditController::class, 'dismissNotifications'])->name('audit.notifications.dismiss');
                Route::post('/crawls/{crawl}/analyze', [AuditController::class, 'analyze'])->name('audit.analyze');
                Route::get('/crawls/{crawl}/status', [AuditController::class, 'status'])->name('audit.status');
            });
        });
    });

    Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');
});

Route::middleware(['auth', 'verified', 'super_admin'])->prefix('/admin')->group(function () {
    Route::get('/users', [AdminUserController::class, 'index'])->name('admin.users');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
