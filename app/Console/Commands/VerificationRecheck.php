<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Services\Crawler\WebsiteVerifier;
use Illuminate\Console\Command;

class VerificationRecheck extends Command
{
    protected $signature = 'verification:recheck {--project= : Only this project id}';

    protected $description = 'Re-check website ownership proofs; projects whose proof disappeared become unverified';

    public function handle(WebsiteVerifier $verifier): int
    {
        $projects = Project::query()
            ->whereNotNull('verified_at')->where('status', ProjectStatus::Active->value)
            ->when($this->option('project'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')->get();

        $kept = $lost = $skipped = 0;
        foreach ($projects as $project) {
            $result = $verifier->recheck($project);
            match (true) {
                $result->success => $kept++,
                $result->inconclusive => $skipped++,
                default => $lost++,
            };
        }

        $this->info("Checked {$projects->count()} project(s): {$kept} still verified, {$lost} lost verification, {$skipped} could not be checked.");

        return self::SUCCESS;
    }
}
