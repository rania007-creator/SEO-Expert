<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SuperAdminSeeder::class);
        $this->call(PlanSeeder::class); // Module A1: free, starter, professional, agency

        // Demo accounts share a documented password: never create them on a deployed instance.
        if (app()->environment('local', 'testing')) {
            $this->call(DemoSeeder::class);
            $this->call(AdminDemoSeeder::class);
        }
    }
}
