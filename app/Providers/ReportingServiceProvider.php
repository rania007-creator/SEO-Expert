<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\ActionStatus;
use App\Events\CrawlCompleted;
use App\Jobs\Dashboard\RefreshDashboardSummaryJob;
use App\Models\Action;
use App\Models\MetricSnapshot;
use App\Models\SyncRun;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Module 12 wiring that lives outside Modules 2–11 (no file of those modules changes for it):
 *  - the dashboard summary refresh after CrawlCompleted, a finished Google sync, a metric snapshot and a completed action (guide M12.2). The audit
 *    analysis that follows a crawl is written by Module 4 with a query update (no model event), so DashboardService::summary() also recomputes
 *    when a crawl was analysed after the stored summary;
 *  - the rate limiters of the exports, report generation and share links (M12.6, M12.8).
 */
class ReportingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(30)->by('exports:'.(Auth::id() ?? $request->ip())));
        RateLimiter::for('report-generate', fn (Request $request) => Limit::perMinute(10)->by('report-generate:'.(Auth::id() ?? $request->ip())));
        RateLimiter::for('share-download', fn (Request $request) => Limit::perMinute(30)->by('share-download:'.$request->ip()));
        foreach (['dashboard-read' => 60, 'dashboard-refresh' => 6, 'reports-read' => 120, 'reports-write' => 30, 'report-logo' => 10, 'report-download' => 30] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($name.':'.(Auth::id() ?? $request->ip())));
        }

        Event::listen(CrawlCompleted::class, fn (CrawlCompleted $e) => self::refresh((int) $e->crawl->project_id));

        SyncRun::saved(function (SyncRun $run) {
            if ($run->wasChanged('status') && in_array($run->status, [SyncRun::SUCCESS, SyncRun::PARTIAL], true)) {
                self::refresh((int) $run->project_id);
            }
        });
        MetricSnapshot::saved(fn (MetricSnapshot $s) => self::refresh((int) $s->project_id));
        Action::updated(function (Action $action) {
            if ($action->wasChanged('status') && $action->status === ActionStatus::Completed) {
                self::refresh((int) $action->project_id);
            }
        });
    }

    public const DEBOUNCE_SECONDS = 30;

    /**
     * Queues one refresh after the commit. Debounced per project: the first event of a burst (a snapshot backfill saves up to 90 rows) queues a
     * job that runs DEBOUNCE_SECONDS later and therefore sees every change of the burst; the other events of the window queue nothing.
     * A problem queuing it is reported and never reaches the caller.
     */
    public static function refresh(int $projectId): void
    {
        try {
            if (! Cache::add('dashboard:'.$projectId.':refresh-queued', 1, self::DEBOUNCE_SECONDS)) {
                return;
            }
            RefreshDashboardSummaryJob::dispatch($projectId)->delay(now()->addSeconds(self::DEBOUNCE_SECONDS));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
