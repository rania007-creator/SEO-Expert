<?php

namespace Database\Factories;

use App\Enums\CrawlStatus;
use App\Enums\CrawlTrigger;
use App\Models\Crawl;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Crawl> */
class CrawlFactory extends Factory
{
    protected $model = Crawl::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'status' => CrawlStatus::Queued,
            'trigger' => CrawlTrigger::Manual,
            'config_snapshot' => ['max_pages' => 100, 'max_depth' => 3, 'include_sitemap' => true],
        ];
    }

    /** A finished crawl (does not hold the project lock). */
    public function completedCrawl(): static
    {
        return $this->state(fn () => [
            'status' => CrawlStatus::Completed,
            'started_at' => now()->subMinutes(5),
            'finished_at' => now()->subMinutes(4),
            'progress_pct' => 100,
        ]);
    }

    public function running(): static
    {
        return $this->state(fn (array $a) => [
            'status' => CrawlStatus::Running,
            'started_at' => now(),
            'active_project_id' => $a['project_id'] instanceof Project ? $a['project_id']->id : $a['project_id'],
        ]);
    }

    public function forProject(Project $project): static
    {
        return $this->state(fn () => ['project_id' => $project->id]);
    }
}
