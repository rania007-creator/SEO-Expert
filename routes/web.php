<?php

use App\Http\Controllers\Actions\ActionCenterController;
use App\Http\Controllers\Admin\AdminAlertController;
use App\Http\Controllers\Admin\AdminAuditController;
use App\Http\Controllers\Admin\AdminHomeController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\AdminProblemController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AdminProjectController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminSetupController;
use App\Http\Controllers\Admin\AdminSubscriptionController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Audit\AuditController;
use App\Http\Controllers\Audit\AuditExportController;
use App\Http\Controllers\Audit\AuditPdfExportController;
use App\Http\Controllers\Audit\AuditSettingsController;
use App\Http\Controllers\Audit\IssueController;
use App\Http\Controllers\Audit\OnPageController;
use App\Http\Controllers\Audit\OnPageExportController;
use App\Http\Controllers\Audit\OnPagePdfExportController;
use App\Http\Controllers\Competitors\CompetitorsController;
use App\Http\Controllers\Crawls\CrawlController;
use App\Http\Controllers\Crawls\CrawlExportController;
use App\Http\Controllers\Crawls\CrawlPdfExportController;
use App\Http\Controllers\Crawls\PageController;
use App\Http\Controllers\Dashboard\SeoDashboardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Exports\ExportsController;
use App\Http\Controllers\Integrations\GoogleConnectionController;
use App\Http\Controllers\Integrations\GoogleController;
use App\Http\Controllers\Integrations\ProjectEntryController;
use App\Http\Controllers\Keywords\KeywordsController;
use App\Http\Controllers\Monitoring\ActionMonitoringController;
use App\Http\Controllers\Monitoring\AlertsController;
use App\Http\Controllers\Monitoring\MonitoringController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Projects\InvitationController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\TeamController;
use App\Http\Controllers\Projects\VerificationController;
use App\Http\Controllers\Recommendations\RecommendationsController;
use App\Http\Controllers\Reports\ReportBrandingController;
use App\Http\Controllers\Reports\ReportSchedulesController;
use App\Http\Controllers\Reports\ReportsController;
use App\Http\Controllers\Reports\SharedReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // The dashboard is the project list until Module 12 adds the real dashboard.
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');

    Route::get('/team', [TeamController::class, 'overview'])->name('team.index');
    Route::get('/crawls', [CrawlController::class, 'overview'])->name('crawls.overview');
    // Project-less entry pages of the Google Data and Keywords sidebar links: redirect, access empty state or project picker.
    Route::get('/google', [ProjectEntryController::class, 'google'])->name('google.overview');
    // Module 5: Google redirects the owner back here after consent (the URL registered in Google Cloud; the state ties it to user and project).
    Route::get('/integrations/google/callback', [GoogleConnectionController::class, 'callback'])->middleware('throttle:20,1')->name('google.callback');
    Route::get('/keywords', [ProjectEntryController::class, 'keywords'])->name('keywords.overview');
    Route::get('/competitors', [ProjectEntryController::class, 'competitors'])->name('competitors.overview');
    Route::get('/recommendations', [ProjectEntryController::class, 'recommendations'])->name('recommendations.overview');
    Route::get('/actions', [ProjectEntryController::class, 'actions'])->name('actions.overview');
    Route::get('/seo-dashboard', [ProjectEntryController::class, 'seoDashboard'])->name('seo-dashboard.overview');
    Route::get('/reports', [ProjectEntryController::class, 'reports'])->name('reports.overview');
    Route::get('/monitoring', [ProjectEntryController::class, 'monitoring'])->name('monitoring.overview');
    // Module 11: the user's own in-app notifications (the header bell).
    Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read', [NotificationsController::class, 'readAll'])->middleware('throttle:30,1')->name('notifications.read');

    // Every route below is project-scoped: membership is enforced by scoped route binding + middleware.
    Route::prefix('/projects/{project}')->middleware(['project.member', 'project.current'])->group(function () {
        Route::get('/', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('/settings', [ProjectController::class, 'edit'])->name('projects.edit');
        Route::patch('/settings', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('/', [ProjectController::class, 'destroy'])->name('projects.destroy');

        // Module 5: Google Search Console and Analytics. Read: every member; connect, properties, disconnect: owner; sync now: owner + SEO manager.
        Route::middleware('project.verified')->prefix('/google')->group(function () {
            Route::get('/', [GoogleController::class, 'index'])->name('google.index');
            Route::get('/data', [GoogleController::class, 'data'])->name('google.data');
            Route::get('/rows', [GoogleController::class, 'rows'])->name('google.rows');
            Route::get('/status', [GoogleController::class, 'status'])->name('google.status');
            Route::get('/export', [GoogleController::class, 'export'])->middleware('throttle:30,1')->name('google.export');
            Route::post('/connect', [GoogleConnectionController::class, 'connect'])->middleware('throttle:10,1')->name('google.connect');
            Route::post('/sync', [GoogleConnectionController::class, 'sync'])->middleware('throttle:google-sync')->name('google.sync');
            Route::post('/properties', [GoogleConnectionController::class, 'saveProperties'])->name('google.properties');
            Route::post('/properties/refresh', [GoogleConnectionController::class, 'refreshProperties'])->middleware('throttle:10,1')->name('google.properties.refresh');
            Route::delete('/', [GoogleConnectionController::class, 'disconnect'])->name('google.disconnect');
        });

        // Module 6: keywords, rankings and opportunities. Read: every member; add, import, edit, delete, refresh: owner + SEO manager; provider connection: owner.
        Route::middleware('project.verified')->prefix('/keywords')->scopeBindings()->group(function () {
            Route::get('/', [KeywordsController::class, 'index'])->name('keywords.index');
            Route::get('/overview', [KeywordsController::class, 'overview'])->name('keywords.overview.data');
            Route::get('/list', [KeywordsController::class, 'list'])->name('keywords.list');
            Route::get('/opportunities', [KeywordsController::class, 'opportunities'])->name('keywords.opportunities');
            Route::get('/export', [KeywordsController::class, 'export'])->middleware('throttle:keywords')->name('keywords.export');
            Route::get('/export/pdf', [KeywordsController::class, 'exportPdf'])->middleware('throttle:keywords')->name('keywords.export.pdf');
            Route::post('/', [KeywordsController::class, 'store'])->middleware('throttle:keywords')->name('keywords.store');
            Route::post('/import', [KeywordsController::class, 'import'])->middleware('throttle:keywords')->name('keywords.import');
            Route::post('/refresh', [KeywordsController::class, 'refresh'])->middleware('throttle:keywords')->name('keywords.refresh');
            Route::post('/provider', [KeywordsController::class, 'connectProvider'])->middleware('throttle:keywords')->name('keywords.provider');
            Route::delete('/provider', [KeywordsController::class, 'disconnectProvider'])->name('keywords.provider.disconnect');
            Route::post('/provider/refresh', [KeywordsController::class, 'refreshProvider'])->middleware('throttle:keywords')->name('keywords.provider.refresh');
            Route::get('/{keyword}', [KeywordsController::class, 'show'])->whereNumber('keyword')->name('keywords.show');
            Route::get('/{keyword}/related', [KeywordsController::class, 'related'])->whereNumber('keyword')->middleware('throttle:keywords')->name('keywords.related');
            Route::patch('/{keyword}', [KeywordsController::class, 'update'])->whereNumber('keyword')->middleware('throttle:keywords')->name('keywords.update');
            Route::delete('/{keyword}', [KeywordsController::class, 'destroy'])->whereNumber('keyword')->name('keywords.destroy');
        });

        // Module 7: competitors, keyword gaps and content gaps. Read: every member; add, switch, remove, refresh, plan/dismiss: owner + SEO manager.
        Route::middleware('project.verified')->prefix('/competitors')->group(function () {
            Route::get('/', [CompetitorsController::class, 'index'])->name('competitors.index');
            Route::get('/data', [CompetitorsController::class, 'data'])->name('competitors.data');
            Route::get('/export/{kind}', [CompetitorsController::class, 'export'])->middleware('throttle:competitors')->name('competitors.export');
            Route::post('/', [CompetitorsController::class, 'store'])->middleware('throttle:competitors')->name('competitors.store');
            Route::post('/refresh', [CompetitorsController::class, 'refresh'])->middleware('throttle:competitors')->name('competitors.refresh');
            Route::post('/suggestions/{suggestion}/accept', [CompetitorsController::class, 'acceptSuggestion'])->whereNumber('suggestion')->middleware('throttle:competitors')->name('competitors.suggestions.accept');
            Route::delete('/suggestions/{suggestion}', [CompetitorsController::class, 'dismissSuggestion'])->whereNumber('suggestion')->name('competitors.suggestions.dismiss');
            Route::patch('/keyword-gaps/{gap}', [CompetitorsController::class, 'updateKeywordGap'])->whereNumber('gap')->middleware('throttle:competitors')->name('competitors.keyword-gaps.update');
            Route::patch('/content-gaps/{gap}', [CompetitorsController::class, 'updateContentGap'])->whereNumber('gap')->middleware('throttle:competitors')->name('competitors.content-gaps.update');
            Route::patch('/{competitor}', [CompetitorsController::class, 'update'])->whereNumber('competitor')->middleware('throttle:competitors')->name('competitors.update');
            Route::delete('/{competitor}', [CompetitorsController::class, 'destroy'])->whereNumber('competitor')->name('competitors.destroy');
            Route::post('/{competitor}/refresh', [CompetitorsController::class, 'refreshOne'])->whereNumber('competitor')->middleware('throttle:competitors')->name('competitors.refresh.one');
        });

        // Module 8 (static frontend preview): renders sample data only, reads no data, calls no AI provider.
        // Module 8: AI recommendations, content assistant, internal links, search intent. Read: every member. Generate and decide: owner + SEO manager. Briefs: editor and above.
        Route::middleware('project.verified')->prefix('/recommendations')->group(function () {
            Route::get('/', [RecommendationsController::class, 'index'])->name('recommendations.index');
            Route::get('/data', [RecommendationsController::class, 'data'])->name('recommendations.data');
            Route::get('/export', [RecommendationsController::class, 'export'])->middleware('throttle:ai')->name('recommendations.export');
            Route::post('/generate', [RecommendationsController::class, 'generate'])->middleware('throttle:ai')->name('recommendations.generate');
            Route::post('/from-source', [RecommendationsController::class, 'fromSource'])->middleware('throttle:ai')->name('recommendations.from-source');
            Route::patch('/{recommendation}/advice', [RecommendationsController::class, 'editAdvice'])->whereNumber('recommendation')->name('recommendations.advice');
            Route::post('/content', [RecommendationsController::class, 'content'])->middleware('throttle:ai')->name('recommendations.content');
            Route::patch('/content/{suggestion}', [RecommendationsController::class, 'updateContent'])->whereNumber('suggestion')->name('recommendations.content.update');
            Route::patch('/links/{link}', [RecommendationsController::class, 'updateLink'])->whereNumber('link')->name('recommendations.links.update');
            Route::patch('/intents/{label}', [RecommendationsController::class, 'updateIntent'])->whereNumber('label')->name('recommendations.intents.update');
            Route::post('/{recommendation}/regenerate', [RecommendationsController::class, 'regenerate'])->whereNumber('recommendation')->middleware('throttle:ai')->name('recommendations.regenerate');
            Route::patch('/{recommendation}', [RecommendationsController::class, 'update'])->whereNumber('recommendation')->name('recommendations.update');
        });

        // Module 9: SEO Action Center. Read: every member. Edit, assign, comment, submit, complete by hand: editor and above. Approve, reject, schedule, reopen, retry: owner + SEO manager.
        Route::middleware('project.verified')->prefix('/actions')->group(function () {
            Route::get('/', [ActionCenterController::class, 'index'])->name('actions.index');
            Route::get('/data', [ActionCenterController::class, 'data'])->name('actions.data');
            Route::get('/export', [ActionCenterController::class, 'export'])->middleware('throttle:exports')->name('actions.export');
            Route::get('/{action}', [ActionCenterController::class, 'show'])->whereNumber('action')->name('actions.show');
            Route::post('/sync', [ActionCenterController::class, 'sync'])->middleware('throttle:30,1')->name('actions.sync');
            Route::post('/bulk-approve', [ActionCenterController::class, 'bulkApprove'])->middleware('throttle:30,1')->name('actions.bulk-approve');
            Route::post('/from-recommendation/{recommendation}', [ActionCenterController::class, 'fromRecommendation'])->whereNumber('recommendation')->name('actions.from-recommendation');
            Route::post('/from-link/{link}', [ActionCenterController::class, 'fromLink'])->whereNumber('link')->name('actions.from-link');
            Route::post('/{action}/submit', [ActionCenterController::class, 'submit'])->whereNumber('action')->name('actions.submit');
            Route::post('/{action}/confirmation', [ActionCenterController::class, 'confirmation'])->whereNumber('action')->middleware('throttle:30,1')->name('actions.confirmation');
            Route::post('/{action}/approve', [ActionCenterController::class, 'approve'])->whereNumber('action')->middleware('throttle:30,1')->name('actions.approve');
            Route::post('/{action}/reject', [ActionCenterController::class, 'reject'])->whereNumber('action')->name('actions.reject');
            Route::patch('/{action}', [ActionCenterController::class, 'edit'])->whereNumber('action')->name('actions.edit');
            Route::post('/{action}/schedule', [ActionCenterController::class, 'schedule'])->whereNumber('action')->name('actions.schedule');
            Route::post('/{action}/unschedule', [ActionCenterController::class, 'unschedule'])->whereNumber('action')->name('actions.unschedule');
            Route::post('/{action}/assign', [ActionCenterController::class, 'assign'])->whereNumber('action')->name('actions.assign');
            Route::post('/{action}/comments', [ActionCenterController::class, 'comment'])->whereNumber('action')->middleware('throttle:30,1')->name('actions.comment');
            Route::post('/{action}/complete', [ActionCenterController::class, 'complete'])->whereNumber('action')->name('actions.complete');
            Route::post('/{action}/reopen', [ActionCenterController::class, 'reopen'])->whereNumber('action')->name('actions.reopen');
            Route::post('/{action}/retry', [ActionCenterController::class, 'retry'])->whereNumber('action')->name('actions.retry');
            // Module 11: live re-check of a completed change (manager+) and its before/after impact (every member).
            Route::post('/{action}/recheck', [ActionMonitoringController::class, 'recheck'])->whereNumber('action')->middleware('throttle:30,1')->name('actions.recheck');
            Route::get('/{action}/impact', [ActionMonitoringController::class, 'impact'])->whereNumber('action')->middleware('throttle:60,1')->name('actions.impact');
        });

        // Module 11: monitoring trends and the alerts center (view: every member; acknowledge/resolve: owner and SEO manager).
        Route::middleware('project.verified')->group(function () {
            Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
            Route::get('/alerts', [AlertsController::class, 'index'])->name('alerts.index');
            Route::get('/alerts/preferences', [AlertsController::class, 'preferences'])->name('alerts.preferences');
            Route::post('/alerts/preferences', [AlertsController::class, 'savePreferences'])->middleware('throttle:30,1')->name('alerts.preferences.save');
            Route::post('/alerts/{alert}/acknowledge', [AlertsController::class, 'acknowledge'])->whereNumber('alert')->middleware('throttle:60,1')->name('alerts.acknowledge');
            Route::post('/alerts/{alert}/resolve', [AlertsController::class, 'resolve'])->whereNumber('alert')->middleware('throttle:60,1')->name('alerts.resolve');
        });

        // Module 12: SEO dashboard, reports and exports. View and download: every member. Generate, regenerate, delete, share, schedule, branding: owner + SEO manager.
        // Named rate limiters (ReportingServiceProvider), so these routes never share a counter with the numeric throttles of other modules.
        Route::middleware('project.verified')->group(function () {
            Route::get('/seo-dashboard', [SeoDashboardController::class, 'index'])->name('seo-dashboard.index');
            Route::get('/seo-dashboard/data', [SeoDashboardController::class, 'data'])->middleware('throttle:dashboard-read')->name('seo-dashboard.data');
            Route::get('/seo-dashboard/trend', [SeoDashboardController::class, 'trend'])->middleware('throttle:dashboard-read')->name('seo-dashboard.trend');
            Route::post('/seo-dashboard/refresh', [SeoDashboardController::class, 'refresh'])->middleware('throttle:dashboard-refresh')->name('seo-dashboard.refresh');

            Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
            Route::get('/reports/data', [ReportsController::class, 'data'])->middleware('throttle:reports-read')->name('reports.data');
            Route::post('/reports', [ReportsController::class, 'store'])->middleware('throttle:report-generate')->name('reports.store');
            Route::post('/reports/subscription', [ReportsController::class, 'subscription'])->middleware('throttle:reports-write')->name('reports.subscription');
            Route::get('/reports/{report}/download', [ReportsController::class, 'download'])->whereNumber('report')->middleware('throttle:report-download')->name('reports.download');
            Route::post('/reports/{report}/regenerate', [ReportsController::class, 'regenerate'])->whereNumber('report')->middleware('throttle:report-generate')->name('reports.regenerate');
            Route::delete('/reports/{report}', [ReportsController::class, 'destroy'])->whereNumber('report')->middleware('throttle:reports-write')->name('reports.destroy');
            Route::post('/reports/{report}/share', [ReportsController::class, 'share'])->whereNumber('report')->middleware('throttle:reports-write')->name('reports.share');
            Route::delete('/reports/{report}/share', [ReportsController::class, 'revokeShare'])->whereNumber('report')->middleware('throttle:reports-write')->name('reports.share.revoke');
            Route::post('/reports/schedules', [ReportSchedulesController::class, 'store'])->middleware('throttle:reports-write')->name('reports.schedules.store');
            Route::patch('/reports/schedules/{schedule}', [ReportSchedulesController::class, 'update'])->whereNumber('schedule')->middleware('throttle:reports-write')->name('reports.schedules.update');
            Route::delete('/reports/schedules/{schedule}', [ReportSchedulesController::class, 'destroy'])->whereNumber('schedule')->middleware('throttle:reports-write')->name('reports.schedules.destroy');
            Route::post('/reports/branding', [ReportBrandingController::class, 'update'])->middleware('throttle:reports-write')->name('reports.branding.update');
            Route::get('/reports/branding/logo', [ReportBrandingController::class, 'logo'])->middleware('throttle:reports-read')->name('reports.branding.logo');
            Route::post('/reports/branding/logo', [ReportBrandingController::class, 'storeLogo'])->middleware('throttle:report-logo')->name('reports.branding.logo.store');
            Route::delete('/reports/branding/logo', [ReportBrandingController::class, 'destroyLogo'])->middleware('throttle:reports-write')->name('reports.branding.logo.destroy');

            Route::middleware('throttle:exports')->prefix('/exports')->group(function () {
                Route::get('/dashboard', [ExportsController::class, 'dashboard'])->name('exports.dashboard');
                Route::get('/alerts', [ExportsController::class, 'alerts'])->name('exports.alerts');
                Route::get('/opportunities', [ExportsController::class, 'opportunities'])->name('exports.opportunities');
            });
        });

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
            Route::get('/crawls/{crawl}/export', CrawlExportController::class)->middleware(['project.verified', 'throttle:exports'])->name('crawls.export');
            Route::get('/crawls/{crawl}/export/pdf', CrawlPdfExportController::class)->middleware('project.verified')->name('crawls.export.pdf');
            Route::get('/crawls/{crawl}/pages/{page}', [PageController::class, 'show'])->middleware('project.verified')->name('crawls.pages.show');

            // Module 3: technical audit. Read: every member; ignore/reopen/re-run/settings: owner + SEO manager.
            Route::middleware('project.verified')->prefix('/audit')->group(function () {
                Route::get('/', [AuditController::class, 'overview'])->name('audit.overview');
                Route::get('/issues', [IssueController::class, 'index'])->name('audit.issues');
                Route::get('/issues/export', AuditExportController::class)->middleware('throttle:exports')->name('audit.export');
                Route::get('/issues/export/pdf', AuditPdfExportController::class)->name('audit.export.pdf');
                Route::get('/issues/type/{rule}', [IssueController::class, 'rule'])->where('rule', '[A-Z0-9_]+')->name('audit.rule');
                Route::post('/issues/type/{rule}/bulk', [IssueController::class, 'bulk'])->where('rule', '[A-Z0-9_]+')->name('audit.rule.bulk');
                Route::post('/issues/{issue}/ignore', [IssueController::class, 'ignore'])->name('audit.issues.ignore');
                Route::post('/issues/{issue}/reopen', [IssueController::class, 'reopen'])->name('audit.issues.reopen');
                Route::get('/settings', [AuditSettingsController::class, 'edit'])->name('audit.settings');
                Route::patch('/settings', [AuditSettingsController::class, 'update'])->name('audit.settings.update');
                // Module 4: on-page and content analysis. Read: every member; target keyword of a page: owner, SEO manager, editor.
                Route::get('/onpage', [OnPageController::class, 'index'])->name('onpage.index');
                Route::get('/onpage/export', OnPageExportController::class)->middleware('throttle:exports')->name('onpage.export');
                Route::get('/onpage/export/pdf', OnPagePdfExportController::class)->name('onpage.export.pdf');
                Route::get('/crawls/{crawl}/onpage/{page}', [OnPageController::class, 'show'])->name('onpage.show');
                Route::patch('/crawls/{crawl}/onpage/{page}/keyword', [OnPageController::class, 'keyword'])->name('onpage.keyword');
                Route::patch('/keywords', [AuditSettingsController::class, 'keywords'])->name('audit.keywords.update');
                Route::post('/notifications/dismiss', [AuditController::class, 'dismissNotifications'])->name('audit.notifications.dismiss');
                Route::post('/crawls/{crawl}/analyze', [AuditController::class, 'analyze'])->name('audit.analyze');
                Route::get('/crawls/{crawl}/status', [AuditController::class, 'status'])->name('audit.status');
            });
        });
    });

});

// Manual invitation link: public on purpose (the invited person has no account yet); the unguessable single-use token is the credential.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:60,1')->name('invitations.show');
Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->middleware('throttle:20,1')->name('invitations.accept');

// Module 12: a shared report. Public on purpose: the random token (stored hashed, expiring, revocable) is the credential; view-only, rate limited.
Route::get('/shared-reports/{token}', SharedReportController::class)->where('token', '[A-Za-z0-9]{20,100}')->middleware('throttle:share-download')->name('reports.shared');

// Module A1: platform administration. Every route here needs a signed-in, verified Super Admin; it never opens /projects/{project}.
// Only the project-summary and audit pages are reachable for projects, and neither has a write route.
Route::middleware(['auth', 'verified', 'super_admin', 'throttle:admin'])->prefix('/admin')->group(function () {
    Route::get('/', AdminHomeController::class)->name('admin.home');

    Route::get('/users', [AdminUserController::class, 'index'])->name('admin.users');
    Route::get('/users/inactive', [AdminUserController::class, 'inactive'])->name('admin.users.inactive');
    Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('admin.users.show');
    Route::get('/users/{user}/profile', [AdminUserController::class, 'profile'])->name('admin.users.profile');
    Route::post('/users/{user}/approve', [AdminUserController::class, 'approve'])->name('admin.users.approve');
    Route::post('/users/{user}/reject', [AdminUserController::class, 'reject'])->name('admin.users.reject');
    Route::post('/users/{user}/deactivate', [AdminUserController::class, 'deactivate'])->name('admin.users.deactivate');
    Route::post('/users/{user}/activate', [AdminUserController::class, 'activate'])->name('admin.users.activate');
    Route::post('/users/{user}/unlock', [AdminUserController::class, 'unlock'])->name('admin.users.unlock');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
    Route::patch('/users/{user}/memberships/{membership}', [AdminUserController::class, 'changeRole'])->name('admin.users.role');

    Route::get('/settings', [AdminSettingsController::class, 'index'])->name('admin.settings');
    Route::patch('/settings', [AdminSettingsController::class, 'updateGroup'])->name('admin.settings.group');
    Route::delete('/settings', [AdminSettingsController::class, 'resetGroup'])->name('admin.settings.group.reset');
    Route::patch('/settings/{key}', [AdminSettingsController::class, 'update'])->name('admin.settings.update');
    Route::delete('/settings/{key}', [AdminSettingsController::class, 'reset'])->name('admin.settings.reset');

    Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->name('admin.subscriptions');
    Route::post('/subscriptions/plans', [AdminSubscriptionController::class, 'storePlan'])->name('admin.subscriptions.plans.store');
    Route::patch('/subscriptions/plans/{plan}', [AdminSubscriptionController::class, 'updatePlan'])->name('admin.subscriptions.plans.update');
    Route::post('/subscriptions/plans/{plan}/deactivate', [AdminSubscriptionController::class, 'deactivatePlan'])->name('admin.subscriptions.plans.deactivate');
    Route::post('/subscriptions/assign', [AdminSubscriptionController::class, 'assign'])->name('admin.subscriptions.assign');

    // Read-only: GET only (asserted by a test).
    Route::get('/projects', [AdminProjectController::class, 'index'])->name('admin.projects');
    // {target}, not {project}: this is not a project-scoped route and must never be bound through membership.
    Route::get('/projects/{target}/summary', [AdminProjectController::class, 'summary'])->whereNumber('target')->name('admin.projects.summary');
    Route::post('/projects/{target}/status/{state}', [AdminProjectController::class, 'setStatus'])->whereNumber('target')->name('admin.projects.status');
    Route::get('/projects/{target}', [AdminProjectController::class, 'show'])->whereNumber('target')->name('admin.projects.show');
    Route::get('/audit', [AdminAuditController::class, 'index'])->name('admin.audit');
    Route::get('/audit/export', [AdminAuditController::class, 'export'])->middleware('throttle:admin-export')->name('admin.audit.export');
    Route::get('/audit/{log}', [AdminAuditController::class, 'show'])->whereNumber('log')->name('admin.audit.show');

    Route::get('/problems', [AdminProblemController::class, 'index'])->name('admin.problems');
    Route::get('/problems/{problem}', [AdminProblemController::class, 'show'])->name('admin.problems.show');
    Route::post('/problems/{problem}/action', [AdminProblemController::class, 'action'])->name('admin.problems.action');

    Route::get('/alerts', [AdminAlertController::class, 'index'])->name('admin.alerts');
    Route::get('/alert-settings', [AdminAlertController::class, 'settings'])->name('admin.alert-settings');
    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('admin.notifications');
    Route::post('/notifications/read-all', [AdminNotificationController::class, 'readAll'])->name('admin.notifications.read-all');
    Route::post('/notifications/{id}/read', [AdminNotificationController::class, 'read'])->name('admin.notifications.read');
    Route::delete('/notifications/{id}', [AdminNotificationController::class, 'destroy'])->name('admin.notifications.destroy');
    Route::get('/profile', AdminProfileController::class)->name('admin.profile');
    Route::patch('/alerts/preferences', [AdminAlertController::class, 'preferences'])->name('admin.alerts.preferences');
    Route::post('/alerts/{alert}/acknowledge', [AdminAlertController::class, 'acknowledge'])->name('admin.alerts.acknowledge');
    Route::post('/alerts/{alert}/resolve', [AdminAlertController::class, 'resolve'])->name('admin.alerts.resolve');
});

// First-start Super Admin setup link: signed + expiring + single use. Deliberately NOT under /admin (that prefix is Super Admin only).
Route::middleware('throttle:10,1')->group(function () {
    Route::get('/setup/admin/{token}', [AdminSetupController::class, 'show'])->middleware('signed')->name('admin.setup.show');
    Route::post('/setup/admin/{token}', [AdminSetupController::class, 'store'])->name('admin.setup.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
