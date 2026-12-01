<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which Shopify app a partner connects through and a store was installed with.
 * Null = the main public app; otherwise a key from config('shopify.extra_apps').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('shopify_app', 50)->nullable()->after('sync_interval_seconds');
        });
        Schema::table('stores', function (Blueprint $table) {
            $table->string('shopify_app', 50)->nullable()->after('auth_type');
        });
    }

    public function down(): void
    {
        Schema::table('partners', fn (Blueprint $table) => $table->dropColumn('shopify_app'));
        Schema::table('stores', fn (Blueprint $table) => $table->dropColumn('shopify_app'));
    }
};
