<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Roles + permissions: safe in every environment (incl. production).
        $this->call(RolePermissionSeeder::class);

        // Demo accounts (known passwords): local/qa only, never production.
        if (! app()->environment('production')) {
            $this->call(DemoUsersSeeder::class);
        }
    }
}
