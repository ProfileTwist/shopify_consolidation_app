<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Partner users belong to the partner (org), not a single store, and carry a
 * role on that partner. Re-points existing partner_users from store_id to the
 * store's partner_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_users', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->after('id')
                ->constrained('partners')->cascadeOnDelete();
            $table->string('role')->default('admin')->after('email');
        });

        if (Schema::hasColumn('partner_users', 'store_id')) {
            foreach (DB::table('partner_users')->get() as $pu) {
                $partnerId = DB::table('stores')->where('id', $pu->store_id)->value('partner_id');
                if ($partnerId) {
                    DB::table('partner_users')->where('id', $pu->id)->update(['partner_id' => $partnerId]);
                }
            }

            Schema::table('partner_users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('store_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('partner_users', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('id')
                ->constrained('stores')->cascadeOnDelete();
            $table->dropConstrainedForeignId('partner_id');
            $table->dropColumn('role');
        });
    }
};
