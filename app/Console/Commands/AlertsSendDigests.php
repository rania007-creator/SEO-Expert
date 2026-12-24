<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Alert;
use App\Models\AlertPreference;
use App\Models\Project;
use App\Models\User;
use App\Notifications\AlertDigestNotification;
use Illuminate\Console\Command;

/** Module 11: one daily e-mail per project for members who chose the digest, listing the alerts of the last 24 hours (nothing to say: no e-mail). */
class AlertsSendDigests extends Command
{
    protected $signature = 'alerts:send-digests';

    protected $description = 'E-mail the daily alert summary to members who chose the digest';

    public function handle(): int
    {
        $sent = 0;
        AlertPreference::query()->where('type', '*')->where('digest', true)->orderBy('id')->get()->each(function (AlertPreference $p) use (&$sent) {
            $user = User::query()->find($p->user_id);
            $project = Project::query()->find($p->project_id);
            if ($user === null || $project === null || ! $project->memberships()->where('user_id', $user->id)->exists()) {
                return;
            }
            $alerts = Alert::query()->where('project_id', $project->id)->where('last_triggered_at', '>=', now()->subDay())->orderByRaw("FIELD(severity, 'critical', 'warning', 'info')")->limit(20)->get();
            if ($alerts->isNotEmpty()) {
                $user->notify(new AlertDigestNotification($project, $alerts->all()));
                $sent++;
            }
        });
        $this->info("Queued {$sent} digest(s).");

        return self::SUCCESS;
    }
}
