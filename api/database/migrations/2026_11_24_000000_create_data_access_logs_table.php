<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit log of dashboard requests that return customer personal data
 * (orders and payouts include customer name and email).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_access_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 50);   // user (staff) or partner_user
            $table->unsignedBigInteger('actor_id');
            $table->string('actor_email')->nullable();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->string('query', 500)->nullable();
            $table->unsignedSmallInteger('status');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['actor_type', 'actor_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_access_logs');
    }
};
