<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\IntegrationStatus;
use App\Jobs\Google\SyncGoogleDataJob;
use App\Models\Integration;
use App\Models\SyncRun;
use Illuminate\Console\Command;

/** Daily scheduled import: one queued job per usable Google connection, staggered so Google is not hit all at once. */
class GoogleSyncAll extends Command
{
    protected $signature = 'google:sync {--project= : Only this project id}';

    protected $description = 'Queue the incremental Google Search Console / Analytics import for every connected project';

    public function handle(): int
    {
        $query = Integration::query()->with('project')
            ->where('provider', 'google_search_console')
            ->whereIn('status', [IntegrationStatus::Connected->value, IntegrationStatus::Error->value])
            ->whereNotNull('property_identifier');
        if ($this->option('project')) {
            $query->where('project_id', (int) $this->option('project'));
        }

        $queued = 0;
        foreach ($query->orderBy('id')->get() as $integration) {
            $project = $integration->project;
            if ($project === null || ! $project->isVerified() || $project->deactivated_at !== null) {
                continue;   // paused until the website is verified again
            }
            $run = SyncRun::create(['integration_id' => $integration->id, 'project_id' => $integration->project_id, 'type' => 'incremental', 'status' => SyncRun::QUEUED]);
            SyncGoogleDataJob::dispatch($integration->id, $run->id)->delay(now()->addSeconds(30 * $queued));
            $queued++;
        }

        $this->info("Queued {$queued} Google sync job(s).");

        return self::SUCCESS;
    }
}
