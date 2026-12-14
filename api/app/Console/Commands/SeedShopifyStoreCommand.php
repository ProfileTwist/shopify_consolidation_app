<?php

namespace App\Console\Commands;

use App\Models\Store;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Seeds a connected Shopify store (dev/test only) with real catalog products and
 * orders whose line items REFERENCE those products (via variant id). After a
 * sync, each order line item links to its catalog Product.
 *
 * Needs the token to have write_products + write_draft_orders.
 */
class SeedShopifyStoreCommand extends Command
{
    protected $signature = 'shopify:seed-store
        {--store= : Store id to seed}
        {--count=15 : How many orders to create}
        {--products=8 : How many catalog products to create}
        {--keep : Keep existing products/orders instead of wiping first}';

    protected $description = 'Seed a Shopify store with products + product-linked orders (dev stores only)';

    private string $base;

    public function handle(): int
    {
        $store = Store::find($this->option('store'));
        if (! $store || $store->auth_type === 'mock' || ! $store->access_token) {
            $this->error('Pass --store=<id> for a real (connected) store with an Admin API token.');
            return self::FAILURE;
        }

        $this->base = "https://{$store->shop_domain}/admin/api/" . config('shopify.api_version');
        $http = fn (): PendingRequest => Http::withHeaders(['X-Shopify-Access-Token' => app(\App\Services\Shopify\ShopifyOAuth::class)->accessToken($store)])
            ->timeout(config('shopify.timeout'));

        if (! $this->option('keep')) {
            $this->wipe($http, 'orders.json?status=any&limit=250', 'orders', 'order');
            $this->wipe($http, 'products.json?limit=250', 'products', 'product');
        }

        // 1. Create products and capture each one's default variant id.
        $catalog = [
            ['Cabernet Sauvignon', 'Napa Cellars', 'Wine', 82.00],
            ['Kentucky Straight Bourbon', 'Old Barrel Co', 'Whiskey', 54.00],
            ['Hazy IPA 6-pack', 'Coastal Brewing', 'Beer', 15.00],
            ['Silver Tequila', 'Agave Sol', 'Tequila', 39.00],
            ['Prosecco DOC', 'Veneto Vines', 'Wine', 22.00],
            ['Single Malt Scotch', 'Highland Reserve', 'Whiskey', 78.00],
            ['London Dry Gin', 'Botanica', 'Gin', 29.00],
            ['Spiced Rum', 'Islander', 'Rum', 24.00],
        ];
        $productCount = min((int) $this->option('products'), count($catalog));
        $variants = []; // [variant_id, price, title]
        for ($p = 0; $p < $productCount; $p++) {
            [$title, $vendor, $type, $price] = $catalog[$p];
            $res = $http()->post("{$this->base}/products.json", [
                'product' => [
                    'title' => $title,
                    'vendor' => $vendor,
                    'product_type' => $type,
                    'status' => 'active',
                    'variants' => [['price' => (string) $price, 'inventory_quantity' => random_int(10, 200)]],
                ],
            ]);
            if ($res->status() === 403) {
                $this->warn('403 on products — token lacks write_products. Reconnect to grant it.');
                return self::FAILURE;
            }
            if ($res->failed()) {
                $this->error("Product '{$title}' failed ({$res->status()}): " . $res->body());
                continue;
            }
            $variants[] = ['id' => $res->json('product.variants.0.id'), 'price' => $price, 'title' => $title];
            $this->line("Created product: {$title}");
        }

        if (empty($variants)) {
            $this->error('No products created — cannot create product-linked orders.');
            return self::FAILURE;
        }

        // 2. Create orders whose line items reference those product variants.
        $count = (int) $this->option('count');
        $created = 0;
        for ($i = 1; $i <= $count; $i++) {
            // Pick a few distinct products for this order.
            $keys = (array) array_rand($variants, min(count($variants), random_int(1, 4)));
            $lineItems = [];
            foreach ($keys as $vi) {
                $lineItems[] = ['variant_id' => $variants[$vi]['id'], 'quantity' => random_int(1, 6)];
            }

            $draft = $http()->post("{$this->base}/draft_orders.json", [
                'draft_order' => [
                    'line_items' => $lineItems,
                    'email' => "customer{$i}@example.com",
                    'tags' => 'seed',
                ],
            ]);
            if ($draft->failed()) {
                $this->error("Draft {$i} failed ({$draft->status()}): " . $draft->body());
                if ($draft->status() === 403) {
                    return self::FAILURE;
                }
                continue;
            }

            $complete = $http()->put("{$this->base}/draft_orders/{$draft->json('draft_order.id')}/complete.json", [
                'payment_pending' => false,
            ]);
            if ($complete->failed()) {
                $this->error("Complete {$i} failed ({$complete->status()}): " . $complete->body());
                continue;
            }
            $created++;
            $this->line("Created order {$created}/{$count}");
        }

        $this->info("Done — {$productCount} products + {$created} product-linked orders in {$store->shop_domain}. Run a sync to pull them.");
        return self::SUCCESS;
    }

    /** Delete all existing records of a type (dev-store cleanup). */
    private function wipe(callable $http, string $listPath, string $key, string $resource): void
    {
        $res = $http()->get("{$this->base}/{$listPath}");
        $items = $res->json($key, []);
        foreach ($items as $item) {
            $http()->delete("{$this->base}/{$resource}s/{$item['id']}.json");
        }
        $this->line('Wiped ' . count($items) . " existing {$key}.");
    }
}
