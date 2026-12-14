<?php

namespace App\Services\Shopify;

use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Handles the Shopify OAuth "install" handshake used by the one-click connect:
 *
 *   1. buildAuthorizeUrl()  -> redirect merchant to Shopify to approve scopes
 *   2. (Shopify redirects back with code + hmac + shop)
 *   3. verifyHmac()         -> confirm the callback really came from Shopify
 *   4. exchangeCodeForToken -> swap the code for an expiring offline token
 *      (accessToken() refreshes it before it runs out)
 *   5. registerWebhooks()   -> subscribe order webhooks to the webhook service
 */
class ShopifyOAuth
{
    /**
     * Credentials for one of the Shopify apps this backend serves. Null (or an
     * unknown key) = the main public app; otherwise a key from shopify.extra_apps.
     *
     * An extra app may set its own "scopes"; otherwise it requests shopify.scopes.
     *
     * @return array{key: ?string, name: string, client_id: ?string, client_secret: ?string, scopes: string}
     */
    public function app(?string $key = null): array
    {
        $extra = $key ? (config('shopify.extra_apps')[$key] ?? null) : null;
        if (is_array($extra)) {
            return [
                'key' => $key,
                'name' => (string) ($extra['name'] ?? $key),
                'client_id' => $extra['client_id'] ?? null,
                'client_secret' => $extra['client_secret'] ?? null,
                'scopes' => (string) ($extra['scopes'] ?? config('shopify.scopes')),
            ];
        }

        return [
            'key' => null,
            'name' => (string) config('shopify.app_name'),
            'client_id' => config('shopify.client_id'),
            'client_secret' => config('shopify.client_secret'),
            'scopes' => (string) config('shopify.scopes'),
        ];
    }

    /** Whether $key names an extra app (null always counts: the main app). */
    public function hasApp(?string $key): bool
    {
        return $key === null || is_array(config('shopify.extra_apps')[$key] ?? null);
    }

    /**
     * Every app this backend serves, for the admin app picker.
     *
     * @return list<array{key: ?string, name: string}>
     */
    public function apps(): array
    {
        $list = [['key' => null, 'name' => (string) config('shopify.app_name')]];
        foreach (array_keys(config('shopify.extra_apps') ?? []) as $key) {
            $list[] = ['key' => (string) $key, 'name' => $this->app((string) $key)['name']];
        }

        return $list;
    }

    public function isConfigured(?string $app = null): bool
    {
        $a = $this->app($app);

        return ! empty($a['client_id']) && ! empty($a['client_secret']);
    }

    /**
     * Normalize user input ("mystore", "mystore.myshopify.com", a URL) into a
     * canonical "<handle>.myshopify.com", or null if it isn't a valid shop.
     */
    public function normalizeDomain(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = preg_replace('#^https?://#', '', $host);
        $host = explode('/', $host)[0];

        if (! str_contains($host, '.')) {
            $host .= '.myshopify.com';
        }

        return preg_match('/^[a-z0-9][a-z0-9\-]*\.myshopify\.com$/', $host) ? $host : null;
    }

    /**
     * Build the Shopify authorize URL. The `state` (a CSRF nonce) must be
     * echoed back and verified in the callback.
     */
    public function buildAuthorizeUrl(string $shopDomain, string $state, ?string $app = null): string
    {
        $a = $this->app($app);
        $query = http_build_query([
            'client_id' => $a['client_id'],
            'scope' => $a['scopes'],
            'redirect_uri' => config('shopify.redirect_uri'),
            'state' => $state,
        ]);

        return "https://{$shopDomain}/admin/oauth/authorize?{$query}";
    }

    public function newState(): string
    {
        return Str::random(40);
    }

    /**
     * Verify the HMAC on the OAuth callback query params (Shopify signs all
     * params except `hmac`, sorted, as a query string, HMAC-SHA256 hex).
     *
     * @param  array<string, mixed>  $params
     */
    public function verifyHmac(array $params, ?string $app = null): bool
    {
        $hmac = $params['hmac'] ?? null;
        if (! $hmac) {
            return false;
        }

        unset($params['hmac'], $params['signature']);
        ksort($params);

        $computed = hash_hmac('sha256', http_build_query($params), (string) $this->app($app)['client_secret']);

        return hash_equals($computed, (string) $hmac);
    }

    /**
     * Exchange the authorization code for an expiring offline token. Shopify no
     * longer accepts non-expiring tokens: the access token lasts about an hour
     * and comes with a 90-day refresh token (see accessToken()).
     *
     * @return array{access_token: string, refresh_token: ?string, token_expires_at: ?Carbon, refresh_token_expires_at: ?Carbon}
     */
    public function exchangeCodeForToken(string $shopDomain, string $code, ?string $app = null): array
    {
        $creds = $this->app($app);
        $response = Http::asForm()
            ->acceptJson()
            ->timeout(config('shopify.timeout'))
            ->post("https://{$shopDomain}/admin/oauth/access_token", [
                'client_id' => $creds['client_id'],
                'client_secret' => $creds['client_secret'],
                'code' => $code,
                'expiring' => 1,
            ]);

        if ($response->failed() || ! $response->json('access_token')) {
            throw new RuntimeException('Token exchange failed: ' . $response->body());
        }

        return $this->tokenFields($response->json());
    }

    /**
     * A usable Admin API token for this store, refreshing it first when it
     * expires within five minutes. Refreshes are locked per store because each
     * refresh retires the previous refresh token: two at once would lose one.
     */
    public function accessToken(Store $store): string
    {
        if (! $this->needsRefresh($store)) {
            return (string) $store->access_token;
        }

        return Cache::lock("shopify-token-refresh:{$store->id}", 30)->block(20, function () use ($store) {
            // Another worker may have refreshed while we waited for the lock.
            $store->refresh();
            if (! $this->needsRefresh($store)) {
                return (string) $store->access_token;
            }

            $creds = $this->app($store->shopify_app);
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(config('shopify.timeout'))
                ->post("https://{$store->shop_domain}/admin/oauth/access_token", [
                    'grant_type' => 'refresh_token',
                    'client_id' => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'refresh_token' => $store->refresh_token,
                ]);

            if ($response->failed() || ! $response->json('access_token')) {
                throw new RuntimeException("Shopify token refresh failed ({$response->status()}): " . $response->body());
            }

            $fields = $this->tokenFields($response->json());
            // Keep the current refresh token if Shopify didn't send a new one.
            $store->update(array_filter($fields, fn ($v) => $v !== null) + ['access_token' => $fields['access_token']]);

            return $fields['access_token'];
        });
    }

    private function needsRefresh(Store $store): bool
    {
        return $store->refresh_token
            && (! $store->access_token || ! $store->token_expires_at || $store->token_expires_at->lte(now()->addMinutes(5)));
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array{access_token: string, refresh_token: ?string, token_expires_at: ?Carbon, refresh_token_expires_at: ?Carbon}
     */
    private function tokenFields(array $json): array
    {
        $in = fn (string $key) => isset($json[$key]) ? Carbon::now()->addSeconds((int) $json[$key]) : null;

        return [
            'access_token' => (string) $json['access_token'],
            'refresh_token' => $json['refresh_token'] ?? null,
            'token_expires_at' => $in('expires_in'),
            'refresh_token_expires_at' => $in('refresh_token_expires_in'),
        ];
    }

    /**
     * Whether Shopify still accepts this store's access token. Only a 401/403 counts as
     * revoked (e.g. the app was uninstalled and we missed the webhook); network
     * errors and other statuses count as still working, so a Shopify hiccup never
     * forces a merchant through OAuth again.
     */
    public function tokenWorks(Store $store): bool
    {
        try {
            $token = $this->accessToken($store);
        } catch (\Throwable) {
            return false; // the refresh token was rejected or has expired
        }

        try {
            $status = Http::withHeaders(['X-Shopify-Access-Token' => $token])
                ->timeout(5)
                ->get("https://{$store->shop_domain}/admin/api/" . config('shopify.api_version') . '/shop.json')
                ->status();
        } catch (\Throwable) {
            return true;
        }

        return ! in_array($status, [401, 403], true);
    }

    /**
     * Subscribe the order webhooks to the inbound-webhook-api service.
     * Best-effort: skipped if no webhook URL is configured.
     */
    public function registerWebhooks(string $shopDomain, string $accessToken): void
    {
        $webhookUrl = config('shopify.webhook_url');
        if (empty($webhookUrl)) {
            return;
        }

        $version = config('shopify.api_version');
        $topics = ['orders/create', 'orders/updated', 'orders/cancelled', 'orders/fulfilled', 'app/uninstalled'];

        foreach ($topics as $topic) {
            Http::withHeaders(['X-Shopify-Access-Token' => $accessToken])
                ->timeout(config('shopify.timeout'))
                ->post("https://{$shopDomain}/admin/api/{$version}/webhooks.json", [
                    'webhook' => [
                        'topic' => $topic,
                        'address' => rtrim($webhookUrl, '/') . '/api/webhooks/shopify',
                        'format' => 'json',
                    ],
                ]);
        }
    }
}
