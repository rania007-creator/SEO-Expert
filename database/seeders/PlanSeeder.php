<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/** Module A1: creates the plans from config('seo.limits.plans') (free, starter, professional, agency). Safe to repeat; never overwrites edited plans. */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach ((array) config('seo.limits.plans', []) as $slug => $limits) {
            SubscriptionPlan::firstOrCreate(['slug' => $slug], [
                'name' => ucfirst($slug),
                'description' => ucfirst($slug).' plan',
                'limits' => [
                    'projects' => $limits['projects'] ?? null,
                    'pages_per_crawl' => $limits['max_pages'] ?? null,
                    'team_members' => $limits['members'] ?? null,
                ],
                'is_active' => true,
            ]);
        }
    }
}
