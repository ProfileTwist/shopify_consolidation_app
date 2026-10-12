<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves existing vendor accounts out of `users` into the new `partner_users`
 * table (partner admins now live in their own table), then removes the vendor
 * scoping column from `users`, which becomes internal-staff-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Find users currently carrying the "vendor" role and copy them over.
        $vendorRoleId = DB::table('roles')->where('name', 'vendor')->value('id');

        if ($vendorRoleId && Schema::hasColumn('users', 'store_id')) {
            $vendorUserIds = DB::table('model_has_roles')
                ->where('role_id', $vendorRoleId)
                ->where('model_type', \App\Models\User::class)
                ->pluck('model_id');

            $vendors = DB::table('users')->whereIn('id', $vendorUserIds)->get();

            foreach ($vendors as $v) {
                if (! $v->store_id) {
                    continue; // skip malformed vendor rows with no store
                }
                if (DB::table('partner_users')->where('email', $v->email)->exists()) {
                    continue;
                }
                DB::table('partner_users')->insert([
                    'store_id' => $v->store_id,
                    'name' => $v->name,
                    'email' => $v->email,
                    'password' => $v->password,
                    'created_at' => $v->created_at,
                    'updated_at' => $v->updated_at,
                ]);
            }

            // Remove the migrated vendor users + their role rows from the staff table.
            DB::table('model_has_roles')
                ->where('role_id', $vendorRoleId)
                ->where('model_type', \App\Models\User::class)
                ->whereIn('model_id', $vendorUserIds)
                ->delete();
            DB::table('users')->whereIn('id', $vendorUserIds)->delete();
        }

        if (Schema::hasColumn('users', 'store_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('store_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('email')
                ->constrained('stores')->nullOnDelete();
        });
        // Note: vendor rows are not moved back automatically.
    }
};
