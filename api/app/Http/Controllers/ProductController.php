<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Product::query()->with('store');
        $this->scopeToVendor($query, $request);

        $products = $query
            ->when($request->filled('connection_id'), fn ($q) =>
                $q->where('store_id', $request->integer('connection_id')))
            ->when($request->filled('status'), fn ($q) =>
                $q->where('status', $request->string('status')))
            ->when($request->filled('search'), fn ($q) =>
                $q->where(fn ($sub) => $sub
                    ->where('title', 'like', '%' . $request->string('search') . '%')
                    ->orWhere('vendor', 'like', '%' . $request->string('search') . '%')
                    ->orWhere('product_type', 'like', '%' . $request->string('search') . '%')))
            ->orderBy('title')
            ->paginate($request->integer('per_page', 20));

        return ProductResource::collection($products);
    }

    /**
     * A product plus the recent orders that include it (reverse linkage).
     */
    public function show(Request $request, Product $product): JsonResponse
    {
        $this->authorizeStoreAccess($request, $product->store_id);

        $product->load('store');

        $orders = $product->lineItems()
            ->with('order.connection')
            ->get()
            ->map(fn ($li) => $li->order)
            ->filter()
            ->unique('id')
            ->sortByDesc('shopify_created_at')
            ->take(25)
            ->map(fn ($o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'status' => $o->status,
                'financial_status' => $o->financial_status,
                'total_amount' => $o->total_amount,
                'shopify_created_at' => $o->shopify_created_at,
                'store' => $o->connection->name ?? null,
            ])
            ->values();

        return response()->json([
            'product' => (new ProductResource($product))->toArray($request),
            'orders' => $orders,
        ]);
    }
}
