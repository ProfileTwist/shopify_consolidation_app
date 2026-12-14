<?php

namespace App\Services\Shopify;

use App\Models\PrivacyRequest;
use App\Models\SalesOrder;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Acts on Shopify's mandatory privacy webhooks and app/uninstalled.
 *
 *  - customers/data_request: compile everything we hold about the customer for
 *    that shop and keep it on the privacy_requests row, ready to hand to the merchant.
 *  - customers/redact: erase the customer's name/email from their orders.
 *  - shop/redact (48h after uninstall): delete all of the shop's synced data.
 *  - app/uninstalled: stop syncing and drop the access token.
 *
 * Every request is recorded in privacy_requests; a webhook id seen before is skipped.
 */
class ComplianceHandler
{
    public const TOPICS = ['customers/data_request', 'customers/redact', 'shop/redact', 'app/uninstalled'];

    public function handles(string $topic): bool
    {
        return in_array($topic, self::TOPICS, true);
    }

    /** @param array<string, mixed> $payload */
    public function handle(string $topic, string $shopDomain, array $payload, ?string $webhookId = null): ?PrivacyRequest
    {
        if (! $this->handles($topic)) {
            return null;
        }

        $shopDomain = strtolower($shopDomain ?: (string) ($payload['shop_domain'] ?? $payload['myshopify_domain'] ?? ''));

        if ($webhookId && PrivacyRequest::where('webhook_id', $webhookId)->exists()) {
            return null;
        }

        return DB::transaction(function () use ($topic, $shopDomain, $payload, $webhookId) {
            $stores = Store::whereRaw('LOWER(shop_domain) = ?', [$shopDomain])->get();

            $result = match ($topic) {
                'customers/data_request' => $this->dataRequest($stores, $payload),
                'customers/redact' => $this->redactCustomer($stores, $payload),
                'shop/redact' => $this->redactShop($stores),
                'app/uninstalled' => $this->uninstalled($stores),
            };

            Log::info('Shopify privacy webhook processed', ['topic' => $topic, 'shop' => $shopDomain, 'stores' => $stores->count()]);

            return PrivacyRequest::create([
                'topic' => $topic,
                'shop_domain' => $shopDomain,
                'webhook_id' => $webhookId,
                // Don't keep the customer's contact details from the request itself after a redaction.
                'payload' => $topic === 'customers/redact' ? $this->withoutContact($payload) : $payload,
                'result' => $result,
                'processed_at' => now(),
            ]);
        });
    }

    /** @return \Illuminate\Database\Eloquent\Builder<SalesOrder> */
    private function customerOrders($stores, array $payload)
    {
        $email = $payload['customer']['email'] ?? null;
        $orderIds = array_map('strval', $payload['orders_requested'] ?? $payload['orders_to_redact'] ?? []);

        return SalesOrder::whereIn('store_id', $stores->pluck('id'))
            ->where(function ($q) use ($email, $orderIds) {
                $q->whereRaw('1 = 0');
                if ($orderIds) {
                    $q->orWhereIn('shopify_id', $orderIds);
                }
                if ($email) {
                    $q->orWhere('customer_email', $email);
                }
            });
    }

    private function dataRequest($stores, array $payload): array
    {
        $orders = $this->customerOrders($stores, $payload)->with('lineItems')->get();

        return [
            'orders' => $orders->map(fn (SalesOrder $o) => [
                'order_number' => $o->order_number,
                'shopify_id' => $o->shopify_id,
                'name' => $o->account_name,
                'email' => $o->customer_email,
                'total' => (string) $o->total_amount,
                'currency' => $o->currency,
                'created_at' => $o->shopify_created_at?->toIso8601String(),
                'items' => $o->lineItems->map(fn ($li) => [
                    'product' => $li->product_name,
                    'quantity' => (string) $li->quantity,
                    'price' => (string) $li->unit_price,
                ])->all(),
            ])->all(),
        ];
    }

    private function redactCustomer($stores, array $payload): array
    {
        $count = 0;
        $this->customerOrders($stores, $payload)->each(function (SalesOrder $o) use (&$count) {
            $raw = is_array($o->raw) ? OrderScrubber::order($o->raw) : null;
            unset($raw['customer']);
            $o->update(['account_name' => null, 'customer_email' => null, 'raw' => $raw]);
            $count++;
        });

        return ['orders_redacted' => $count];
    }

    private function redactShop($stores): array
    {
        $deleted = ['stores' => $stores->count(), 'orders' => 0, 'payouts' => 0, 'products' => 0];

        foreach ($stores as $store) {
            // Line items and payout transactions cascade from their parents.
            $deleted['orders'] += $store->orders()->delete();
            $deleted['payouts'] += $store->payouts()->delete();
            $deleted['products'] += $store->products()->delete();
            $store->syncRuns()->delete();
            $store->update([
                'is_active' => false,
                'status' => 'redacted',
                'access_token' => null,
                'refresh_token' => null,
                'last_error' => null,
            ]);
        }

        return ['deleted' => $deleted];
    }

    private function uninstalled($stores): array
    {
        foreach ($stores as $store) {
            $store->update(['is_active' => false, 'status' => 'uninstalled', 'access_token' => null, 'refresh_token' => null]);
        }

        return ['stores_deactivated' => $stores->count()];
    }

    private function withoutContact(array $payload): array
    {
        if (isset($payload['customer']) && is_array($payload['customer'])) {
            $payload['customer'] = array_intersect_key($payload['customer'], ['id' => true]);
        }

        return $payload;
    }
}
