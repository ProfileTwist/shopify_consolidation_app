<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo accounts for local/qa only. NEVER run in production (known passwords).
 * DatabaseSeeder skips this when the environment is production.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        // Admin accounts are real users created via `php artisan app:create-admin`,
        // not seeded demo accounts. Internal staff must use @liquorpilot.com, so the
        // demo viewer uses that domain too.
        $viewer = User::updateOrCreate(
            ['email' => 'viewer@liquorpilot.com'],
            ['name' => 'Viewer User', 'password' => Hash::make('password')]
        );
        $viewer->syncRoles(['viewer']);

        // Remove the old non-compliant demo viewer if it still exists.
        User::where('email', 'viewer@demo.test')->delete();
    }
}
