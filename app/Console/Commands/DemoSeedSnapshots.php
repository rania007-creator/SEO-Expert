<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MetricSnapshot;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Local demo data for Module 11 (never in production): 60 days of snapshot figures for one project with a clear traffic drop in the last
 * week, so the Monitoring charts and the traffic-drop alert can be shown without a Google account. Overwrites that project's snapshots.
 */
class DemoSeedSnapshots extends Command
{
    protected $signature = 'demo:seed-snapshots {project : Project id} {--days=60}';

    protected $description = 'Local only: write demo monitoring snapshots with a traffic drop';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Only available in the local and testing environments.');

            return self::FAILURE;
        }
        $project = Project::query()->find((int) $this->argument('project'));
        if ($project === null) {
            $this->error('Project not found.');

            return self::FAILURE;
        }
        $days = max(35, (int) $this->option('days'));
        $today = CarbonImmutable::now()->startOfDay();
        mt_srand($project->id);
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = $today->subDays($i);
            $base = 120 + (int) (15 * sin($i / 3)) + mt_rand(-8, 8);
            $clicks = $i < 7 ? (int) round($base * 0.45) : $base;
            $impr = $clicks * 28 + mt_rand(0, 200);
            MetricSnapshot::query()->updateOrCreate(['project_id' => $project->id, 'date' => $d->toDateString()], [
                'clicks' => $clicks, 'impressions' => $impr, 'ctr' => round($clicks / $impr, 6), 'avg_position' => round(12 + ($i < 7 ? 3 : 0) + mt_rand(-10, 10) / 10, 2),
                'organic_users' => (int) round($clicks * 0.8), 'sessions' => $clicks, 'health_score' => $i < 10 ? 71 : 78,
                'errors_404' => $i < 7 ? 6 : 2, 'errors_5xx' => 0, 'issues_open' => $i < 10 ? 41 : 35, 'actions_completed' => $i % 9 === 0 ? 2 : 0,
            ]);
        }
        $this->info("Wrote {$days} demo day(s). Run: php artisan monitor:evaluate-alerts --project={$project->id}");

        return self::SUCCESS;
    }
}
