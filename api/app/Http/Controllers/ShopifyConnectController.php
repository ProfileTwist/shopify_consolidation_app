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

        // Each partner connects through its own Shopify app (null = the main public app).
        $app = $partner->shopify_app;

        if ($this->oauth->isConfigured($app)) {
            $state = $this->oauth->newState();
            Cache::put("shopify-oauth:{$state}", [
                'shop' => $shop,
                'name' => $name,
                'interval' => $interval,
                'partner_id' => $partner->id,
                'app' => $app,
                'return_to' => $returnTo,
            ], now()->addMinutes(10));

            return response()->json([
                'mode' => 'oauth',
                'url' => $this->oauth->buildAuthorizeUrl($shop, $state, $app),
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

    /**
     * App URL entry point. Shopify sends the merchant here (signed with an HMAC)
     * when they install from the App Store listing, an install link, or open the
     * app from their admin. Already-connected shops go to the confirmation page;
     * otherwise we start OAuth. A store installed this way with no partner yet is
     * attached to one by staff afterwards.
     *
     * Each Shopify app has its own App URL: /api/shopify/install for the main app,
     * /api/shopify/install/{app} for an extra app such as a retailer-branded one.
     */
    public function install(Request $request, ?string $app = null): RedirectResponse
    {
        $frontend = rtrim(config('shopify.frontend_url'), '/');
        $shop = $this->oauth->normalizeDomain((string) $request->query('shop'));

        if (! $shop || ! $this->oauth->hasApp($app) || ! $this->oauth->isConfigured($app)
            || ! $this->oauth->verifyHmac($request->query(), $app)) {
            return redirect()->away("{$frontend}/installed?error=bad_request");
        }

        $existing = Store::where('shop_domain', $shop)->first();
        // Already connected through this same app with a working token: nothing to do.
        // Connected through a different app, or the token was revoked (uninstalled and
        // we missed the webhook): run OAuth so the store gets a fresh token for this app.
        if ($existing && $existing->is_active && $existing->access_token && $existing->shopify_app === $app
            && $this->oauth->tokenWorks($existing)) {
            $appName = rawurlencode($this->oauth->app($app)['name']);

            return redirect()->away("{$frontend}/installed?shop={$shop}&app_name={$appName}");
        }

        $state = $this->oauth->newState();
        Cache::put("shopify-oauth:{$state}", [
            'shop' => $shop,
            'name' => $existing->name ?? $this->nameFromDomain($shop),
            'interval' => $existing->sync_interval_seconds ?? 86400,
            // Installs from the listing have no partner yet. During App Store review this
            // points at the reviewers' demo partner so their store shows up when they sign in.
            'partner_id' => $existing->partner_id ?? (config('shopify.unassigned_partner_id') ?: null),
            'app' => $app,
            'return_to' => '/installed',
        ], now()->addMinutes(10));

        return redirect()->away($this->oauth->buildAuthorizeUrl($shop, $state, $app));
    }

    public function callback(Request $request): RedirectResponse
    {
        $frontend = rtrim(config('shopify.frontend_url'), '/');
        $to = fn (string $path, string $qs) => redirect()->away("{$frontend}{$path}?{$qs}");

        try {
            // The state we stored says which app this install is for, and so which
            // secret Shopify signed the callback with.
            $state = (string) $request->query('state');
            $app = Cache::get("shopify-oauth:{$state}")['app'] ?? null;

            if (! $this->oauth->verifyHmac($request->query(), $app)) {
                return $to('/partners', 'connected=0&error=bad_signature');
            }

            $cached = Cache::pull("shopify-oauth:{$state}");
            $shop = $this->oauth->normalizeDomain((string) $request->query('shop'));

            $returnTo = $cached['return_to'] ?? '/partners';

            if (! $cached || ! $shop || $cached['shop'] !== $shop) {
                return $to($returnTo, 'connected=0&error=bad_state');
            }

            $partnerId = (int) ($cached['partner_id'] ?? 0);
            $token = $this->oauth->exchangeCodeForToken($shop, (string) $request->query('code'), $app);

            // A reinstall with no partner in the request keeps the store's existing partner.
            $partnerId = $partnerId ?: (int) Store::where('shop_domain', $shop)->value('partner_id');

            $store = Store::updateOrCreate(
                ['shop_domain' => $shop],
                [
                    'partner_id' => $partnerId ?: null,
                    'name' => $cached['name'],
                    'platform' => 'shopify',
                    'auth_type' => 'oauth',
                    'shopify_app' => $app,
                    'access_token' => $token['access_token'],
                    'refresh_token' => $token['refresh_token'],
                    'token_expires_at' => $token['token_expires_at'],
                    'refresh_token_expires_at' => $token['refresh_token_expires_at'],
                    'is_active' => true,
                    'status' => 'pending',
                    'payments_enabled' => true,
                    'sync_interval_seconds' => $cached['interval'],
                ]
            );

            $this->oauth->registerWebhooks($shop, $token['access_token']);
            PullShopifyDataJob::dispatch($store->id);

            $appName = rawurlencode($this->oauth->app($app)['name']);

            return $to($returnTo, "connected=1&shop={$shop}&app_name={$appName}");
        } catch (Throwable $e) {
            report($e);
            return $to('/partners', 'connected=0&error=install_failed');
        }
    }

    /** Shopify apps this backend serves, for the partner app picker. */
    public function apps(): JsonResponse
    {
        return response()->json(['data' => $this->oauth->apps()]);
    }

    private function nameFromDomain(string $shop): string
    {
        $handle = Str::before($shop, '.myshopify.com');
        return Str::of($handle)->replace('-', ' ')->title()->value();
    }
}
