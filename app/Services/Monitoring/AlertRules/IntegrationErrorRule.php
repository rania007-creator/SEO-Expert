<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\IntegrationStatus;
use App\Models\Integration;
use App\Models\Project;
use App\Support\Clock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A connection that needs attention: revoked or in error (Google, website, keyword provider), or a Google import that has been failing for
 * `sync_failing_days` days (failed runs and no successful one since). One alert per provider.
 */
class IntegrationErrorRule implements AlertRule
{
    public function type(): AlertType
    {
        return AlertType::IntegrationError;
    }

    public function evaluate(Project $project): array
    {
        $out = [];
        $days = (int) config('seo.alerts.sync_failing_days', 2);
        foreach (Integration::query()->where('project_id', $project->id)->get() as $i) {
            $provider = $i->provider->value;
            $name = ucwords(str_replace('_', ' ', $provider));
            if (in_array($i->status, [IntegrationStatus::Revoked, IntegrationStatus::Error], true)) {
                $revoked = $i->status === IntegrationStatus::Revoked;
                $out[] = new AlertFinding('integration:'.$provider, $revoked ? AlertSeverity::Critical : AlertSeverity::Warning,
                    $revoked ? __(':n access was revoked', ['n' => $name]) : __(':n connection has a problem', ['n' => $name]),
                    __(':e The project owner can reconnect it.', ['e' => mb_substr((string) $i->last_error, 0, 300)]), ['provider' => $provider, 'status' => $i->status->value]);

                continue;
            }
            if ($i->status !== IntegrationStatus::Connected) {
                continue;
            }
            $lastOk = DB::table('sync_runs')->where('integration_id', $i->id)->whereIn('status', ['success', 'partial'])->max('finished_at');
            $failedSince = DB::table('sync_runs')->where('integration_id', $i->id)->where('status', 'failed')
                ->when($lastOk !== null, fn ($q) => $q->where('created_at', '>', $lastOk))->min('created_at');
            if ($failedSince !== null && Clock::now()->diffInDays(Carbon::parse((string) $failedSince), true) >= $days) {
                $out[] = new AlertFinding('sync:'.$provider, AlertSeverity::Warning, __(':n import has been failing for :d days', ['n' => $name, 'd' => $days]),
                    __('No successful import since :t. Open Google Data to see the error.', ['t' => $lastOk ?? __('the connection')]), ['provider' => $provider]);
            }
        }

        return $out;
    }
}
