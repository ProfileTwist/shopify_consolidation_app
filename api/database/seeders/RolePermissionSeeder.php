<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Ensure the cached permission map is fresh before we assign anything.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Permissions
        $permissions = ['view orders', 'manage connections', 'manage users'];
        foreach ($permissions as $name) {
            Permission::findOrCreate($name);
        }

        // Refresh the cache now that the permissions exist, so role assignment sees them.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Roles
        $admin = Role::findOrCreate('admin');
        $admin->syncPermissions($permissions);

        // Managers can view data but NOT manage connections — connection
        // management (adding/removing partner stores) is admin-only.
        $manager = Role::findOrCreate('manager');
        $manager->syncPermissions(['view orders']);

        $viewer = Role::findOrCreate('viewer');
        $viewer->syncPermissions(['view orders']);

        // Partner admins are NOT spatie roles — they live in the partner_users
        // table and are scoped to their store in the controllers.

        // NOTE: demo users are seeded separately in DemoUsersSeeder (non-prod only).
        // This seeder is safe to run in every environment, including production.
    }
}
