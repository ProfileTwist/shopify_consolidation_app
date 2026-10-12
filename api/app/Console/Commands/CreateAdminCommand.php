<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Create (or update) an admin user — used to bootstrap the first real admin in
 * production without seeding a known-password demo account.
 *
 *   php artisan app:create-admin --email=you@liquorpilot.com --name="Jeff"
 *   php artisan app:create-admin --email=you@liquorpilot.com --password='S3cret!'
 *
 * If --password is omitted a strong one is generated and printed once.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'app:create-admin
        {--email= : Admin email (required)}
        {--name= : Display name}
        {--password= : Password (generated if omitted)}';

    protected $description = 'Create or update an admin user and assign the admin role';

    public function handle(): int
    {
        $email = $this->option('email');
        if (! $email) {
            $this->error('--email is required.');
            return self::FAILURE;
        }

        $password = $this->option('password') ?: Str::password(20);
        $generated = ! $this->option('password');

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $this->option('name') ?: Str::of($email)->before('@')->title()->value(),
                'password' => Hash::make($password),
            ]
        );
        $user->syncRoles(['admin']);

        $this->info("Admin ready: {$email}");
        if ($generated) {
            $this->warn("Generated password (store it now, shown once): {$password}");
        }

        return self::SUCCESS;
    }
}
