<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A store belongs to a partner (organization). Backfills one partner per
 * existing store so nothing is left unassigned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->after('id')
                ->constrained('partners')->nullOnDelete();
        });

        // One partner per existing store, carrying over its polling interval.
        foreach (DB::table('stores')->get() as $store) {
            $partnerId = DB::table('partners')->insertGetId([
                'name' => $store->name,
                'is_active' => $store->is_active,
                'sync_interval_seconds' => $store->sync_interval_seconds ?? 60,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('stores')->where('id', $store->id)->update(['partner_id' => $partnerId]);
        }
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_id');
        });
    }
};
