<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Services\Shopify\ShopifyClient;
use App\Services\Shopify\ShopifyOAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Shopify rejects non-expiring offline tokens, so installs request expiring ones
 * and every Admin API call refreshes the token when it's about to run out.
 */
class ShopifyTokenRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'shopify.client_id' => 'cid',
            'shopify.client_secret' => 'secret',
            'shopify.frontend_url' => 'https://app.test',
            'shopify.driver' => 'http',
        ]);
    }

    private function store(array $attrs = []): Store
    {
        return Store::create($attrs + [
            'name' => 'Shop', 'shop_domain' => 'shop.myshopify.com', 'platform' => 'shopify',
            'auth_type' => 'oauth', 'is_active' => true,
            'access_token' => 'old-access', 'refresh_token' => 'old-refresh',
            'token_expires_at' => now()->addHour(),
        ]);
    }

    public function test_install_requests_an_expiring_token_and_saves_the_refresh_token(): void
    {
        Queue::fake();
        Http::fake([
            '*/admin/oauth/access_token' => Http::response([
                'access_token' => 'shpat_new', 'expires_in' => 3600,
                'refresh_token' => 'shprt_new', 'refresh_token_expires_in' => 7776000,
            ]),
            '*' => Http::response([]),
        ]);
        Cache::put('shopify-oauth:st1', [
            'shop' => 'new.myshopify.com', 'name' => 'New', 'interval' => 60,
            'partner_id' => null, 'app' => null, 'return_to' => '/installed',
        ], 600);

        $params = ['shop' => 'new.myshopify.com', 'code' => 'c', 'state' => 'st1', 'timestamp' => '1'];
        ksort($params);
        $params['hmac'] = hash_hmac('sha256', http_build_query($params), 'secret');
        $this->get('/api/shopify/callback?' . http_build_query($params))->assertRedirectContains('connected=1');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/admin/oauth/access_token') && (string) $r['expiring'] === '1');

        $store = Store::where('shop_domain', 'new.myshopify.com')->first();
        $this->assertSame('shpat_new', $store->access_token);
        $this->assertSame('shprt_new', $store->refresh_token);
        $this->assertEqualsWithDelta(now()->addHour()->timestamp, $store->token_expires_at->timestamp, 5);
        $this->assertEqualsWithDelta(now()->addDays(90)->timestamp, $store->refresh_token_expires_at->timestamp, 5);
    }

    public function test_fresh_token_is_used_without_refreshing(): void
    {
        Http::fake();
        $store = $this->store();

        $this->assertSame('old-access', app(ShopifyOAuth::class)->accessToken($store));
        Http::assertNothingSent();
    }

    public function test_token_about_to_expire_is_refreshed_and_rotated(): void
    {
        Http::fake(['*/admin/oauth/access_token' => Http::response([
            'access_token' => 'new-access', 'expires_in' => 3600,
            'refresh_token' => 'new-refresh', 'refresh_token_expires_in' => 7776000,
        ])]);
        $store = $this->store(['token_expires_at' => now()->addMinute()]);

        $this->assertSame('new-access', app(ShopifyOAuth::class)->accessToken($store));

        Http::assertSent(fn ($r) => $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'old-refresh'
            && $r['client_id'] === 'cid' && $r['client_secret'] === 'secret');
        $store->refresh();
        $this->assertSame('new-access', $store->access_token);
        $this->assertSame('new-refresh', $store->refresh_token);
        $this->assertTrue($store->token_expires_at->gt(now()->addMinutes(55)));
    }

    public function test_sync_calls_use_the_refreshed_token(): void
    {
        Http::fake([
            '*/admin/oauth/access_token' => Http::response(['access_token' => 'new-access', 'expires_in' => 3600, 'refresh_token' => 'new-refresh']),
            '*/orders.json*' => Http::response(['orders' => []]),
        ]);
        $store = $this->store(['token_expires_at' => now()->subMinute()]);

        app(ShopifyClient::class)->fetchOrders($store);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/orders.json') && $r->header('X-Shopify-Access-Token') === ['new-access']);
    }

    public function test_rejected_refresh_fails_the_sync_with_a_clear_error(): void
    {
        Http::fake(['*/admin/oauth/access_token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $store = $this->store(['token_expires_at' => now()->subMinute()]);

        $this->expectExceptionMessage('Shopify token refresh failed (400)');
        app(ShopifyOAuth::class)->accessToken($store);
    }

    public function test_reinstall_with_expired_refresh_token_goes_through_oauth(): void
    {
        Http::fake(['*/admin/oauth/access_token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->store(['token_expires_at' => now()->subMinute()]);

        $params = ['shop' => 'shop.myshopify.com', 'timestamp' => '1'];
        ksort($params);
        $params['hmac'] = hash_hmac('sha256', http_build_query($params), 'secret');
        $res = $this->get('/api/shopify/install?' . http_build_query($params));

        $this->assertStringStartsWith('https://shop.myshopify.com/admin/oauth/authorize?', $res->headers->get('Location'));
    }
}
