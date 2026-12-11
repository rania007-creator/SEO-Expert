<?php

namespace Database\Seeders;

use App\Enums\PlatformAlertType;
use App\Enums\PlatformProblemStatus;
use App\Enums\PlatformProblemType;
use App\Models\PlatformAlert;
use App\Models\PlatformProblem;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Local demo data for the administration area: one Super Admin, a settings override, sample problems and alerts. */
class AdminDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PlanSeeder::class);

        $admin = User::firstOrNew(['email' => 'admin@demo.local']);
        $admin->name = 'Alex Admin';
        $admin->password = Hash::make('Password123!');
        $admin->email_verified_at ??= now();
        $admin->is_super_admin = true;
        $admin->save();

        SystemSetting::updateOrCreate(['key' => 'alerts.grouping_window_minutes'], ['value' => '30', 'is_secret' => false, 'updated_by' => $admin->id]);

        PlatformProblem::updateOrCreate(['fingerprint' => 'demo-failed-job'], [
            'type' => PlatformProblemType::FailedJob->value, 'severity' => 'warning', 'status' => PlatformProblemStatus::Open->value,
            'title' => 'Job RunCrawlJob failed on queue crawl', 'details' => ['queue' => 'crawl', 'message' => 'Demo failure'],
            'occurrences' => 2, 'first_detected_at' => now()->subHours(3), 'last_detected_at' => now()->subHour(),
        ]);
        PlatformProblem::updateOrCreate(['fingerprint' => 'demo-locked'], [
            'type' => PlatformProblemType::LockedAccount->value, 'severity' => 'warning', 'status' => PlatformProblemStatus::Waiting->value,
            'title' => 'Sign-in locked after repeated failed attempts', 'details' => ['email' => 'viewer@demo.local'],
            'occurrences' => 1, 'first_detected_at' => now()->subDay(), 'last_detected_at' => now()->subDay(),
        ]);
        PlatformAlert::updateOrCreate(['fingerprint' => 'demo-alert'], [
            'type' => PlatformAlertType::JobFailed->value, 'severity' => 'warning', 'title' => 'Job RunCrawlJob failed on queue crawl',
            'message' => 'A platform problem needs attention: Failed Job.', 'status' => 'open', 'occurrences' => 2,
            'first_triggered_at' => now()->subHours(3), 'last_triggered_at' => now()->subHour(),
        ]);
    }
}
