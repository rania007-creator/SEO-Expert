<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Creates one Super Admin from ADMIN_EMAIL / ADMIN_PASSWORD (via config('seo.admin')). Skipped when unset. */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('seo.admin.email');
        $password = config('seo.admin.password');

        if (! $email || ! $password) {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD are not set: no Super Admin was created.');

            return;
        }

        $user = User::firstOrNew(['email' => mb_strtolower($email)]);
        $user->name = $user->name ?: 'Platform Admin';
        $user->password = Hash::make($password);
        $user->email_verified_at ??= now();
        $user->is_super_admin = true;
        $user->save();
    }
}
