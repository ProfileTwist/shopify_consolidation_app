<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A per-partner public "connect" token. The partner shares a link containing
 * this token with a client/store owner, who self-serves the Shopify install.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('connect_token', 64)->nullable()->unique()->after('name');
        });

        foreach (DB::table('partners')->whereNull('connect_token')->pluck('id') as $id) {
            DB::table('partners')->where('id', $id)->update(['connect_token' => Str::random(40)]);
        }
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropUnique(['connect_token']);
            $table->dropColumn('connect_token');
        });
    }
};
