<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_line_items', function (Blueprint $table) {
            // Shopify product id carried on the order line item...
            $table->string('shopify_product_id')->nullable()->after('shopify_id');
            // ...resolved to the local catalog Product during sync.
            $table->foreignId('product_id')->nullable()->after('shopify_product_id')
                ->constrained('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_line_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn('shopify_product_id');
        });
    }
};
