<?php

namespace App\Services\Shopify;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Handles the Shopify OAuth "install" handshake used by the one-click connect:
 *
 *   1. buildAuthorizeUrl()  -> redirect merchant to Shopify to approve scopes
 *   2. (Shopify redirects back with code + hmac + shop)
 *   3. verifyHmac()         -> confirm the callback really came from Shopify
 *   4. exchangeCodeForToken -> swap the code for a permanent Admin API token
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
     * Exchange the authorization code for a permanent Admin API access token.
     */
    public function exchangeCodeForToken(string $shopDomain, string $code, ?string $app = null): string
    {
        $creds = $this->app($app);
        $response = Http::asJson()
            ->timeout(config('shopify.timeout'))
            ->post("https://{$shopDomain}/admin/oauth/access_token", [
                'client_id' => $creds['client_id'],
                'client_secret' => $creds['client_secret'],
                'code' => $code,
            ]);

        if ($response->failed() || ! $response->json('access_token')) {
            throw new RuntimeException('Token exchange failed: ' . $response->body());
        }

        return (string) $response->json('access_token');
    }

    /**
     * Whether Shopify still accepts this access token. Only a 401/403 counts as
     * revoked (e.g. the app was uninstalled and we missed the webhook); network
     * errors and other statuses count as still working, so a Shopify hiccup never
     * forces a merchant through OAuth again.
     */
    public function tokenWorks(string $shopDomain, string $accessToken): bool
    {
        try {
            $status = Http::withHeaders(['X-Shopify-Access-Token' => $accessToken])
                ->timeout(5)
                ->get("https://{$shopDomain}/admin/api/" . config('shopify.api_version') . '/shop.json')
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
