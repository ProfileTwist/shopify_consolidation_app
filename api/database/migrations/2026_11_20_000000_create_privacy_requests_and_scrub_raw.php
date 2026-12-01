<?php

use App\Services\Shopify\OrderScrubber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit trail of Shopify privacy (GDPR) and uninstall webhooks we acted on.
        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->string('topic');
            $table->string('shop_domain');
            $table->string('webhook_id')->nullable()->unique();
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['shop_domain', 'topic']);
        });

        // Remove phone numbers, addresses and other unused personal data from
        // payloads stored before OrderScrubber existed.
        DB::table('sales_orders')->whereNotNull('raw')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $raw = json_decode($row->raw, true);
                if (is_array($raw) && ! isset($raw['mock'])) {
                    DB::table('sales_orders')->where('id', $row->id)
                        ->update(['raw' => json_encode(OrderScrubber::order($raw))]);
                }
            }
        });

        DB::table('sales_order_line_items')->whereNotNull('raw')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $raw = json_decode($row->raw, true);
                if (is_array($raw) && $raw !== []) {
                    DB::table('sales_order_line_items')->where('id', $row->id)
                        ->update(['raw' => json_encode(OrderScrubber::lineItem($raw))]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
    }
};
