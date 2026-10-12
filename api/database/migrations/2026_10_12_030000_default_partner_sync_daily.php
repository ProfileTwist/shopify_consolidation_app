<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Default partner polling to once per day (86400s). Updates the column default
 * and bumps partners still on the old 60s default.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE partners ALTER COLUMN sync_interval_seconds SET DEFAULT 86400');
        DB::table('partners')->where('sync_interval_seconds', 60)->update(['sync_interval_seconds' => 86400]);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE partners ALTER COLUMN sync_interval_seconds SET DEFAULT 60');
    }
};
