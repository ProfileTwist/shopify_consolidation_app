<?php

namespace App\Http\Controllers;

use App\Models\Payout;
use App\Models\Product;
use App\Models\Store;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatsController extends Controller
{
    /**
     * Headline totals for the dashboard KPI cards, scoped to the vendor's store.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'orders_count' => $this->scopeToVendor(SalesOrder::query(), $request)->count(),
            'orders_total' => (float) $this->scopeToVendor(SalesOrder::query(), $request)->sum('total_amount'),
            'payouts_count' => $this->scopeToVendor(Payout::query(), $request)->count(),
            'payouts_net' => (float) $this->scopeToVendor(Payout::query(), $request)->sum('amount'),
            'stores_count' => $this->scopeToVendor(Store::query(), $request, 'id')->count(),
            'stores_healthy' => $this->scopeToVendor(Store::query(), $request, 'id')->where('status', 'healthy')->count(),
            'products_count' => $this->scopeToVendor(Product::query(), $request)->count(),
        ]);
    }

    /**
     * Month-to-month orders total + payouts net for the last 12 months,
     * scoped to the current partner when a partner admin is signed in.
     */
    public function timeseries(Request $request): JsonResponse
    {
        $months = collect(range(11, 0))
            ->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'));

        // Optional filter to a single store/shop.
        $byStore = fn ($q) => $q->when($request->filled('connection_id'),
            fn ($qq) => $qq->where('store_id', $request->integer('connection_id')));

        $orders = $byStore($this->scopeToVendor(SalesOrder::query(), $request))
            ->selectRaw("DATE_FORMAT(COALESCE(shopify_created_at, created_at), '%Y-%m') as ym, COALESCE(SUM(total_amount),0) as t")
            ->groupBy('ym')->pluck('t', 'ym');
        $orderCounts = $byStore($this->scopeToVendor(SalesOrder::query(), $request))
            ->selectRaw("DATE_FORMAT(COALESCE(shopify_created_at, created_at), '%Y-%m') as ym, COUNT(*) as c")
            ->groupBy('ym')->pluck('c', 'ym');

        $payouts = $byStore($this->scopeToVendor(Payout::query(), $request))
            ->selectRaw("DATE_FORMAT(COALESCE(issued_at, created_at), '%Y-%m') as ym, COALESCE(SUM(amount),0) as t")
            ->groupBy('ym')->pluck('t', 'ym');

        $series = $months->map(fn ($ym) => [
            'month' => $ym,
            'orders_count' => (int) ($orderCounts[$ym] ?? 0),
            'orders_total' => round((float) ($orders[$ym] ?? 0), 2),
            'payouts_net' => round((float) ($payouts[$ym] ?? 0), 2),
        ]);

        return response()->json(['data' => $series]);
    }
}
