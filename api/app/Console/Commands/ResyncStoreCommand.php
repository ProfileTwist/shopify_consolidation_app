<?php

namespace App\Console\Commands;

use App\Jobs\PullShopifyDataJob;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderLineItem;
use App\Models\Store;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Re-pulls a store's data. With --fresh, first clears the store's locally
 * stored orders/products (and their line items) so rows for records that no
 * longer exist upstream don't linger, then runs a clean sync.
 *
 * With --prune-upstream, first removes orders ON Shopify whose line items are
 * not tied to a catalog product (legacy custom-line-item seed data), so a
 * resync pulls only product-linked orders.
 */
class ResyncStoreCommand extends Command
{
    protected $signature = 'shopify:resync {--store= : Store id} {--fresh : Clear local orders/products first} {--prune-upstream : Delete unlinked orders on Shopify first}';

    protected $description = 'Re-sync a store, optionally clearing stale local/upstream data first';

    public function handle(): int
    {
        $store = Store::find($this->option('store'));
        if (! $store) {
            $this->error('Pass --store=<id>.');
            return self::FAILURE;
        }

        if ($this->option('prune-upstream')) {
            $this->pruneUpstreamUnlinkedOrders($store);
        }

        if ($this->option('fresh')) {
            DB::transaction(function () use ($store) {
                $orderIds = SalesOrder::where('store_id', $store->id)->pluck('id');
                SalesOrderLineItem::whereIn('sales_order_id', $orderIds)->delete();
                SalesOrder::where('store_id', $store->id)->delete();
                Product::where('store_id', $store->id)->delete();
            });
            $this->line("Cleared local orders/products for store {$store->id}.");
        }

        PullShopifyDataJob::dispatchSync($store->id);
        $store->refresh();

        $this->info(sprintf(
            'Resynced store %d: %d products, %d orders, %d line items (%d linked to products).',
            $store->id,
            Product::where('store_id', $store->id)->count(),
            SalesOrder::where('store_id', $store->id)->count(),
            SalesOrderLineItem::whereIn('sales_order_id', SalesOrder::where('store_id', $store->id)->pluck('id'))->count(),
            SalesOrderLineItem::whereIn('sales_order_id', SalesOrder::where('store_id', $store->id)->pluck('id'))->whereNotNull('product_id')->count(),
        ));

        return self::SUCCESS;
    }

    /**
     * Delete orders on Shopify that have no product-linked line items.
     */
    private function pruneUpstreamUnlinkedOrders(Store $store): void
    {
        $base = "https://{$store->shop_domain}/admin/api/" . config('shopify.api_version');
        $headers = ['X-Shopify-Access-Token' => app(\App\Services\Shopify\ShopifyOAuth::class)->accessToken($store)];

        $res = Http::withHeaders($headers)->timeout(config('shopify.timeout'))
            ->get("{$base}/orders.json", ['status' => 'any', 'limit' => 250, 'fields' => 'id,name,line_items']);
        $orders = $res->json('orders', []);

        $deleted = 0;
        $failed = 0;
        foreach ($orders as $order) {
            $linked = collect($order['line_items'] ?? [])->contains(fn ($li) => ! empty($li['product_id']));
            if ($linked) {
                continue; // keep product-linked orders
            }
            $del = Http::withHeaders($headers)->timeout(config('shopify.timeout'))
                ->delete("{$base}/orders/{$order['id']}.json");
            if ($del->successful()) {
                $deleted++;
            } else {
                $failed++;
                $this->warn("Could not delete order {$order['id']} ({$del->status()}): " . $del->body());
            }
        }

        $this->line("Upstream prune: deleted {$deleted} unlinked orders, {$failed} could not be deleted.");
    }
}
