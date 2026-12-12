<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\PlatformProblemStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Crawl;
use App\Models\PlatformAlert;
use App\Models\PlatformProblem;
use App\Models\Project;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\View\View;

/** Platform-level overview: counts and recent events across the whole platform. Never shows the content of a project. */
class AdminHomeController extends Controller
{
    public function __invoke(): View
    {
        $week = now()->subDays(7);
        $plans = SubscriptionPlan::query()->withCount('subscriptions')->orderBy('id')->get();
        $free = $plans->firstWhere('slug', 'free');
        $subscribed = (int) $plans->sum('subscriptions_count');

        return view('admin.home', [
            'counts' => [
                'users' => User::count(),
                'pending' => User::where('approval_status', 'pending')->count(),
                'active' => User::where('approval_status', 'approved')->whereNull('suspended_at')->count(),
                'inactive' => User::where('approval_status', 'approved')->whereNotNull('suspended_at')->count(),
                'new_week' => User::where('created_at', '>=', $week)->count(),
                'projects' => Project::count(),
                'verified' => Project::whereNotNull('verified_at')->count(),
                'inactive_projects' => Project::whereNotNull('deactivated_at')->count(),
                'crawls_week' => Crawl::where('created_at', '>=', $week)->count(),
                'problems' => PlatformProblem::where('status', PlatformProblemStatus::Open->value)->count(),
                'alerts' => PlatformAlert::where('status', 'open')->count(),
            ],
            'plans' => $plans,
            'onFree' => max(0, User::where('approval_status', 'approved')->count() - $subscribed) + ($free->subscriptions_count ?? 0),
            'pendingUsers' => User::where('approval_status', 'pending')->latest()->limit(5)->get(['id', 'name', 'email', 'created_at']),
            'recentAudit' => AuditLog::query()->latest('id')->limit(6)->get(),
            'recentAlerts' => PlatformAlert::query()->where('status', 'open')->latest('last_triggered_at')->limit(4)->get(),
        ]);
    }
}
