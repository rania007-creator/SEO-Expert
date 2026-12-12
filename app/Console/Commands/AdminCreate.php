<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Admin\SetupLinkService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Creates a Super Admin WITHOUT a usable password and prints a one-time setup link (valid 24 hours). */
class AdminCreate extends Command
{
    protected $signature = 'admin:create {email : Email address of the Super Admin} {--name=Platform Admin : Display name}';

    protected $description = 'Create a Super Admin account and print a one-time password setup link';

    public function handle(SetupLinkService $links): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user !== null && ! $user->is_super_admin) {
            $this->error('An ordinary account with this email already exists. Super Admins are not created from existing accounts.');

            return self::FAILURE;
        }
        if ($user === null) {
            $user = new User(['name' => (string) $this->option('name'), 'email' => $email]);
            $user->password = Hash::make(Str::random(64)); // never used: the setup link sets the real password
            $user->is_super_admin = true;
            $user->email_verified_at = now();
            $user->save();
        }

        $this->info('Super Admin ready: '.$email);
        $this->line('Setup link (single use, expires in '.config('seo.admin.setup_link_hours').' hours):');
        $this->line($links->issue($user));

        return self::SUCCESS;
    }
}
