<?php

namespace Tests\Feature;

use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopifyInstallTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'shopify.client_id' => 'cid',
            'shopify.client_secret' => 'secret',
            'shopify.frontend_url' => 'https://app.test',
            'shopify.app_name' => 'Main App',
            'shopify.extra_apps' => ['mrd' => ['client_id' => 'mrd-cid', 'client_secret' => 'mrd-secret', 'name' => 'MRD Connector']],
            'shopify.scopes' => 'read_orders,write_products',
        ]);
    }

    private function signed(array $params, string $secret = 'secret', string $path = '/api/shopify/install'): string
    {
        ksort($params);
        $params['hmac'] = hash_hmac('sha256', http_build_query($params), $secret);

        return $path . '?' . http_build_query($params);
    }

    public function test_new_shop_is_sent_to_oauth(): void
    {
        $res = $this->get($this->signed(['shop' => 'new-shop.myshopify.com', 'timestamp' => '1']));

        $res->assertRedirect();
        $this->assertStringStartsWith('https://new-shop.myshopify.com/admin/oauth/authorize?', $res->headers->get('Location'));
    }

    public function test_new_install_is_attached_to_the_unassigned_partner(): void
    {
        $partner = \App\Models\Partner::create(['name' => 'Review Demo']);
        config(['shopify.unassigned_partner_id' => $partner->id]);

        $location = $this->get($this->signed(['shop' => 'new-shop.myshopify.com', 'timestamp' => '1']))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        $this->assertSame($partner->id, \Illuminate\Support\Facades\Cache::get("shopify-oauth:{$q['state']}")['partner_id']);
    }

    public function test_connected_shop_goes_to_installed_page(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*/shop.json' => \Illuminate\Support\Facades\Http::response(['shop' => []])]);
        Store::create(['name' => 'S', 'platform' => 'shopify', 'shop_domain' => 'live.myshopify.com',
            'auth_type' => 'oauth', 'access_token' => 'tok', 'is_active' => true]);

        $this->get($this->signed(['shop' => 'live.myshopify.com', 'timestamp' => '1']))
            ->assertRedirect('https://app.test/installed?shop=live.myshopify.com&app_name=Main%20App');
    }

    public function test_shop_connected_through_another_app_reinstalls_through_this_one(): void
    {
        Store::create(['name' => 'S', 'platform' => 'shopify', 'shop_domain' => 'live.myshopify.com',
            'auth_type' => 'oauth', 'access_token' => 'tok', 'is_active' => true]);

        $location = $this->get($this->signed(['shop' => 'live.myshopify.com', 'timestamp' => '1'], 'mrd-secret', '/api/shopify/install/mrd'))
            ->headers->get('Location');

        $this->assertStringStartsWith('https://live.myshopify.com/admin/oauth/authorize?', $location);
        $this->assertStringContainsString('client_id=mrd-cid', $location);
    }

    public function test_connected_shop_with_revoked_token_goes_through_oauth_again(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*/shop.json' => \Illuminate\Support\Facades\Http::response(['errors' => 'Invalid API key or access token'], 401)]);
        Store::create(['name' => 'S', 'platform' => 'shopify', 'shop_domain' => 'live.myshopify.com',
            'auth_type' => 'oauth', 'access_token' => 'tok', 'is_active' => true]);

        $location = $this->get($this->signed(['shop' => 'live.myshopify.com', 'timestamp' => '1']))->headers->get('Location');

        $this->assertStringStartsWith('https://live.myshopify.com/admin/oauth/authorize?', $location);
    }

    public function test_bad_signature_is_rejected(): void
    {
        $this->get('/api/shopify/install?shop=x.myshopify.com&timestamp=1&hmac=nope')
            ->assertRedirect('https://app.test/installed?error=bad_request');
    }

    public function test_extra_app_install_uses_its_own_credentials(): void
    {
        $url = $this->signed(['shop' => 'mrd-1.myshopify.com', 'timestamp' => '1'], 'mrd-secret', '/api/shopify/install/mrd');
        $location = $this->get($url)->headers->get('Location');

        $this->assertStringContainsString('client_id=mrd-cid', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('mrd', \Illuminate\Support\Facades\Cache::get("shopify-oauth:{$q['state']}")['app']);
    }

    public function test_extra_app_requests_its_own_scopes(): void
    {
        config(['shopify.extra_apps.connector' => ['client_id' => 'c-cid', 'client_secret' => 'c-secret', 'scopes' => 'read_orders']]);

        $url = $this->signed(['shop' => 'new-shop.myshopify.com', 'timestamp' => '1'], 'c-secret', '/api/shopify/install/connector');
        parse_str(parse_url($this->get($url)->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('c-cid', $q['client_id']);
        $this->assertSame('read_orders', $q['scope']);

        $main = $this->signed(['shop' => 'new-shop.myshopify.com', 'timestamp' => '1']);
        parse_str(parse_url($this->get($main)->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('read_orders,write_products', $q['scope']);
    }

    public function test_extra_app_rejects_main_app_signature_and_unknown_app(): void
    {
        $this->get($this->signed(['shop' => 'mrd-1.myshopify.com', 'timestamp' => '1'], 'secret', '/api/shopify/install/mrd'))
            ->assertRedirect('https://app.test/installed?error=bad_request');
        $this->get($this->signed(['shop' => 'x.myshopify.com', 'timestamp' => '1'], 'secret', '/api/shopify/install/nope'))
            ->assertRedirect('https://app.test/installed?error=bad_request');
    }

    public function test_callback_for_extra_app_saves_store_with_app(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Http::fake(['*/admin/oauth/access_token' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok']), '*' => \Illuminate\Support\Facades\Http::response([])]);
        \Illuminate\Support\Facades\Cache::put('shopify-oauth:st1', [
            'shop' => 'mrd-1.myshopify.com', 'name' => 'MRD 1', 'interval' => 60,
            'partner_id' => null, 'app' => 'mrd', 'return_to' => '/installed',
        ], 600);

        $res = $this->get($this->signed(['shop' => 'mrd-1.myshopify.com', 'code' => 'c', 'state' => 'st1', 'timestamp' => '1'], 'mrd-secret', '/api/shopify/callback'));

        $res->assertRedirect('https://app.test/installed?connected=1&shop=mrd-1.myshopify.com&app_name=MRD%20Connector');
        $this->assertSame('mrd', Store::where('shop_domain', 'mrd-1.myshopify.com')->value('shopify_app'));
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_contains($r->url(), 'access_token') && $r['client_id'] === 'mrd-cid');
    }

    public function test_partner_connect_uses_partner_app(): void
    {
        $partner = \App\Models\Partner::create(['name' => 'MRD', 'shopify_app' => 'mrd']);
        $admin = \App\Models\User::factory()->create();
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('manage connections', 'web'));

        $res = $this->actingAs($admin)->postJson('/api/shopify/connect', ['shop_domain' => 'mrd-2', 'partner_id' => $partner->id]);

        $this->assertStringContainsString('client_id=mrd-cid', $res->json('url'));
    }
}
