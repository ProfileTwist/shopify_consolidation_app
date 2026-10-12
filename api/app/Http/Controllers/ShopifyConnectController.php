<?php

namespace App\Http\Controllers;

use App\Jobs\PullShopifyDataJob;
use App\Models\Partner;
use App\Models\Store;
use App\Services\Shopify\ShopifyOAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * One-click "Connect a Shopify store".
 *
 * connect():  the admin enters a shop domain. If the OAuth app is configured we
 *             return the Shopify authorize URL for the browser to redirect to;
 *             otherwise we connect instantly in demo mode (sample data).
 * callback(): Shopify redirects here after the merchant approves — we verify the
 *             HMAC, exchange the code for a token, save the store, register
 *             webhooks, kick off the first sync, and bounce back to the SPA.
 */
class ShopifyConnectController extends Controller
{
    public function __construct(private ShopifyOAuth $oauth)
    {
    }

    /** Admin-initiated connect from inside a partner page. */
    public function connect(Request $request): JsonResponse
    {
        $data = $request->validate([
            'shop_domain' => ['required', 'string'],
            'name' => ['nullable', 'string', 'max:255'],
            // A Shopify store is always connected under a partner organization.
            'partner_id' => ['required', 'exists:partners,id'],
        ]);

        $partner = Partner::findOrFail($data['partner_id']);

        return $this->initiate($data['shop_domain'], $data['name'] ?? null, $partner, "/partners/{$partner->id}");
    }

    /** Public: resolve a partner's self-serve connect token (for the onboarding page). */
    public function publicShow(string $token): JsonResponse
    {
        $partner = Partner::where('connect_token', $token)->first();
        if (! $partner) {
            return response()->json(['message' => 'This connect link is invalid or has expired.'], 404);
        }

        return response()->json(['partner' => ['name' => $partner->name]]);
    }

    /** Public: a client/store owner starts the Shopify install via a shared link. */
    public function publicConnect(Request $request, string $token): JsonResponse
    {
        $partner = Partner::where('connect_token', $token)->first();
        if (! $partner) {
            return response()->json(['message' => 'This connect link is invalid or has expired.'], 404);
        }

        $data = $request->validate([
            'shop_domain' => ['required', 'string'],
        ]);

        return $this->initiate($data['shop_domain'], null, $partner, "/connect/{$token}");
    }

    /**
     * Shared connect logic: start OAuth (or demo-connect) for a shop under a
     * partner, remembering where to send the browser back to afterwards.
     */
    private function initiate(string $shopInput, ?string $name, Partner $partner, string $returnTo): JsonResponse
    {
        $shop = $this->oauth->normalizeDomain($shopInput);
        if (! $shop) {
            return response()->json([
                'message' => 'Enter a valid Shopify domain, e.g. mystore.myshopify.com',
            ], 422);
        }

        $interval = $partner->sync_interval_seconds ?? 60;
        $name = ($name ?: null) ?: $this->nameFromDomain($shop);

        if ($this->oauth->isConfigured()) {
            $state = $this->oauth->newState();
            Cache::put("shopify-oauth:{$state}", [
                'shop' => $shop,
                'name' => $name,
                'interval' => $interval,
                'partner_id' => $partner->id,
                'return_to' => $returnTo,
            ], now()->addMinutes(10));

            return response()->json([
                'mode' => 'oauth',
                'url' => $this->oauth->buildAuthorizeUrl($shop, $state),
            ]);
        }

        if (! config('shopify.allow_demo')) {
            return response()->json([
                'message' => 'Shopify app is not configured. Set SHOPIFY_CLIENT_ID / SHOPIFY_CLIENT_SECRET.',
            ], 422);
        }

        $store = Store::updateOrCreate(
            ['shop_domain' => $shop],
            [
                'partner_id' => $partner->id,
                'name' => $name,
                'platform' => 'shopify',
                'auth_type' => 'mock',
                'is_active' => true,
                'status' => 'pending',
                'payments_enabled' => true,
                'sync_interval_seconds' => $interval,
            ]
        );

        PullShopifyDataJob::dispatch($store->id);

        return response()->json([
            'mode' => 'demo',
            'message' => "Connected {$name} (demo data). Syncing…",
        ]);
    }

    public function callback(Request $request): RedirectResponse
    {
        $frontend = rtrim(config('shopify.frontend_url'), '/');
        $to = fn (string $path, string $qs) => redirect()->away("{$frontend}{$path}?{$qs}");

        try {
            if (! $this->oauth->verifyHmac($request->query())) {
                return $to('/partners', 'connected=0&error=bad_signature');
            }

            $state = (string) $request->query('state');
            $cached = Cache::pull("shopify-oauth:{$state}");
            $shop = $this->oauth->normalizeDomain((string) $request->query('shop'));

            $returnTo = $cached['return_to'] ?? '/partners';

            if (! $cached || ! $shop || $cached['shop'] !== $shop) {
                return $to($returnTo, 'connected=0&error=bad_state');
            }

            $partnerId = (int) ($cached['partner_id'] ?? 0);
            $token = $this->oauth->exchangeCodeForToken($shop, (string) $request->query('code'));

            $store = Store::updateOrCreate(
                ['shop_domain' => $shop],
                [
                    'partner_id' => $partnerId ?: null,
                    'name' => $cached['name'],
                    'platform' => 'shopify',
                    'auth_type' => 'oauth',
                    'access_token' => $token,
                    'is_active' => true,
                    'status' => 'pending',
                    'payments_enabled' => true,
                    'sync_interval_seconds' => $cached['interval'],
                ]
            );

            $this->oauth->registerWebhooks($shop, $token);
            PullShopifyDataJob::dispatch($store->id);

            return $to($returnTo, "connected=1&shop={$shop}");
        } catch (Throwable $e) {
            report($e);
            return $to('/partners', 'connected=0&error=install_failed');
        }
    }

    private function nameFromDomain(string $shop): string
    {
        $handle = Str::before($shop, '.myshopify.com');
        return Str::of($handle)->replace('-', ' ')->title()->value();
    }
}
