<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local demo data only. All demo users share the password "Password123!" (documented in README).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $make = fn (string $name, string $email) => User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make('Password123!'), 'email_verified_at' => now()],
        );

        $owner = $make('Olivia Owner', 'owner@demo.local');
        $manager = $make('Marcus Manager', 'manager@demo.local');
        $editor = $make('Emma Editor', 'editor@demo.local');
        $viewer = $make('Victor Viewer', 'viewer@demo.local');

        $acme = Project::firstOrCreate(
            ['owner_id' => $owner->id, 'domain' => 'acme-store.com'],
            ['name' => 'Acme Store', 'base_url' => 'https://acme-store.com', 'business_type' => 'ecommerce',
                'industry' => 'Retail', 'country' => 'US', 'language' => 'en', 'verification_token' => 'demo-token-acme', 'status' => 'active'],
        );
        $blog = Project::firstOrCreate(
            ['owner_id' => $manager->id, 'domain' => 'demo-blog.org'],
            ['name' => 'Demo Blog', 'base_url' => 'https://demo-blog.org', 'business_type' => 'blog',
                'industry' => 'Travel', 'country' => 'GB', 'language' => 'en', 'verification_token' => 'demo-token-blog', 'status' => 'active'],
        );

        $members = [
            [$acme, $owner, Role::Owner], [$acme, $manager, Role::SeoManager], [$acme, $editor, Role::Editor], [$acme, $viewer, Role::Viewer],
            [$blog, $manager, Role::Owner], [$blog, $owner, Role::Viewer],
        ];
        foreach ($members as [$project, $user, $role]) {
            ProjectUser::updateOrCreate(['project_id' => $project->id, 'user_id' => $user->id], ['role' => $role->value]);
        }

        ProjectInvitation::updateOrCreate(
            ['project_id' => $acme->id, 'email' => 'newcomer@demo.local'],
            ['role' => Role::Editor->value, 'token_hash' => ProjectInvitation::hashToken('demo-invitation-token'),
                'expires_at' => now()->addDays(7), 'invited_by' => $owner->id],
        );
    }
}
