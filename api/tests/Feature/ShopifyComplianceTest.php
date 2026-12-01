<?php

namespace Tests\Feature;

use App\Console\Commands\ProcessShopifyWebhooksCommand;
use App\Models\PrivacyRequest;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Services\Shopify\ComplianceHandler;
use App\Services\Shopify\OrderScrubber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopifyComplianceTest extends TestCase
{
    use RefreshDatabase;

    private function store(string $domain = 'shop-a.myshopify.com'): Store
    {
        return Store::create([
            'name' => $domain, 'platform' => 'shopify', 'shop_domain' => $domain,
            'auth_type' => 'oauth', 'access_token' => 'tok', 'is_active' => true, 'status' => 'healthy',
        ]);
    }

    private function order(Store $store, string $id, ?string $email): SalesOrder
    {
        $order = SalesOrder::create([
            'store_id' => $store->id, 'shopify_id' => $id, 'order_number' => "#$id",
            'account_name' => 'Pat Doe', 'customer_email' => $email, 'total_amount' => 10,
            'raw' => OrderScrubber::order(['id' => $id, 'total_price' => '10.00', 'customer' => ['id' => 99, 'phone' => '555']]),
        ]);
        $order->lineItems()->create(['shopify_id' => "$id-1", 'product_name' => 'Gin', 'quantity' => 1, 'unit_price' => 10, 'total_price' => 10]);

        return $order;
    }

    public function test_scrubber_drops_contact_details(): void
    {
        $clean = OrderScrubber::order([
            'id' => 1, 'total_price' => '5.00', 'email' => 'a@b.c', 'phone' => '555',
            'shipping_address' => ['address1' => '1 Main'], 'billing_address' => ['zip' => '1'],
            'browser_ip' => '1.2.3.4', 'note' => 'call me',
            'customer' => ['id' => 7, 'email' => 'a@b.c', 'default_address' => ['city' => 'X']],
            'line_items' => [['id' => 2, 'title' => 'Gin', 'destination_location' => ['address1' => '1 Main']]],
        ]);

        $this->assertSame(['id' => 1, 'total_price' => '5.00', 'line_items' => [['id' => 2, 'title' => 'Gin']], 'customer' => ['id' => 7]], $clean);
    }

    public function test_customer_data_request_exports_only_that_customer(): void
    {
        $store = $this->store();
        $this->order($store, '1', 'pat@example.com');
        $this->order($store, '2', 'other@example.com');
        $this->order($this->store('shop-b.myshopify.com'), '3', 'pat@example.com');

        $req = app(ComplianceHandler::class)->handle('customers/data_request', 'shop-a.myshopify.com', [
            'customer' => ['id' => 99, 'email' => 'pat@example.com'], 'orders_requested' => ['1'],
        ], 'wh-1');

        $this->assertCount(1, $req->result['orders']);
        $this->assertSame('#1', $req->result['orders'][0]['order_number']);
        $this->assertSame('Gin', $req->result['orders'][0]['items'][0]['product']);
    }

    public function test_customer_redact_erases_name_and_email(): void
    {
        $store = $this->store();
        $a = $this->order($store, '1', 'pat@example.com');
        $b = $this->order($store, '2', 'other@example.com');

        $req = app(ComplianceHandler::class)->handle('customers/redact', 'shop-a.myshopify.com', [
            'customer' => ['id' => 99, 'email' => 'pat@example.com', 'phone' => '555'], 'orders_to_redact' => ['1'],
        ], 'wh-2');

        $a->refresh();
        $this->assertNull($a->account_name);
        $this->assertNull($a->customer_email);
        $this->assertArrayNotHasKey('customer', $a->raw);
        $this->assertSame('other@example.com', $b->fresh()->customer_email);
        $this->assertSame(['id' => 99], $req->payload['customer']);
    }

    public function test_shop_redact_deletes_shop_data_and_token(): void
    {
        $store = $this->store();
        $this->order($store, '1', 'pat@example.com');
        $other = $this->store('shop-b.myshopify.com');
        $this->order($other, '2', 'x@example.com');

        app(ComplianceHandler::class)->handle('shop/redact', 'SHOP-A.myshopify.com', ['shop_domain' => 'shop-a.myshopify.com'], 'wh-3');

        $store->refresh();
        $this->assertSame(0, $store->orders()->count());
        $this->assertNull($store->access_token);
        $this->assertFalse($store->is_active);
        $this->assertSame(1, $other->orders()->count());
    }

    public function test_uninstall_deactivates_store_and_duplicate_webhooks_are_ignored(): void
    {
        $store = $this->store();
        $handler = app(ComplianceHandler::class);

        $handler->handle('app/uninstalled', 'shop-a.myshopify.com', [], 'wh-4');
        $this->assertNull($handler->handle('app/uninstalled', 'shop-a.myshopify.com', [], 'wh-4'));

        $store->refresh();
        $this->assertFalse($store->is_active);
        $this->assertSame('uninstalled', $store->status);
        $this->assertSame(1, PrivacyRequest::count());
    }

    public function test_queue_message_is_routed_and_order_topics_are_ignored(): void
    {
        $this->store();
        $command = app(ProcessShopifyWebhooksCommand::class);
        $handler = app(ComplianceHandler::class);
        $msg = fn (string $topic) => json_encode([
            'source' => 'shopify',
            'headers' => ['topic' => $topic, 'shop_domain' => 'shop-a.myshopify.com', 'webhook_id' => "id-$topic"],
            'body' => ['shop_domain' => 'shop-a.myshopify.com'],
        ]);

        $command->processMessage($handler, $msg('orders/create'));
        $command->processMessage($handler, $msg('shop/redact'));

        $this->assertSame(['shop/redact'], PrivacyRequest::pluck('topic')->all());
    }
}
