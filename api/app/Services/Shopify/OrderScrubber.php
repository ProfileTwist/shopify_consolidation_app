<?php

namespace App\Services\Shopify;

/**
 * Data minimization for stored Shopify payloads.
 *
 * We keep the raw order JSON for reconciliation, but only an allowlist of
 * non-personal fields. Customer name and email live in their own columns
 * (account_name / customer_email); phone numbers, addresses, IPs, notes and
 * browser details are never stored. The customer is reduced to its id so
 * customers/redact requests can still be matched.
 */
class OrderScrubber
{
    private const ORDER_KEYS = [
        'id', 'admin_graphql_api_id', 'name', 'order_number', 'number',
        'created_at', 'updated_at', 'processed_at', 'closed_at', 'cancelled_at', 'cancel_reason',
        'currency', 'presentment_currency', 'financial_status', 'fulfillment_status', 'confirmed', 'test',
        'total_price', 'subtotal_price', 'total_tax', 'total_discounts', 'total_line_items_price',
        'current_total_price', 'current_subtotal_price', 'current_total_tax', 'current_total_discounts',
        'total_shipping_price_set', 'total_price_set', 'subtotal_price_set', 'total_tax_set',
        'taxes_included', 'tax_lines', 'discount_codes', 'source_name', 'tags',
        'gateway', 'payment_gateway_names', 'line_items',
    ];

    private const LINE_ITEM_KEYS = [
        'id', 'admin_graphql_api_id', 'product_id', 'variant_id', 'title', 'variant_title', 'name',
        'sku', 'vendor', 'quantity', 'current_quantity', 'price', 'price_set', 'total_discount',
        'taxable', 'tax_lines', 'requires_shipping', 'fulfillment_status', 'gift_card', 'product_exists',
    ];

    /** @param array<string, mixed> $order */
    public static function order(array $order): array
    {
        $clean = array_intersect_key($order, array_flip(self::ORDER_KEYS));

        if (isset($clean['line_items']) && is_array($clean['line_items'])) {
            $clean['line_items'] = array_map(
                fn ($li) => is_array($li) ? self::lineItem($li) : $li,
                $clean['line_items'],
            );
        }

        if (isset($order['customer']['id'])) {
            $clean['customer'] = ['id' => $order['customer']['id']];
        }

        return $clean;
    }

    /** @param array<string, mixed> $lineItem */
    public static function lineItem(array $lineItem): array
    {
        return array_intersect_key($lineItem, array_flip(self::LINE_ITEM_KEYS));
    }
}
