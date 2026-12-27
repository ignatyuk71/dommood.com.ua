<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MarketingIntegration;
use App\Models\MarketingIntegrationCredential;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketingAttributionTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_tiktok_add_to_cart_sends_only_tiktok_server_event(): void
    {
        Http::fake([
            'https://business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK'], 200),
        ]);

        $this->enablePixelProvider('meta');
        $this->enablePixelProvider('tiktok');
        $product = $this->makeProduct();

        $response = $this
            ->postJson(route('cart.items.store').'?ttclid=tt-click&utm_source=tiktok&utm_medium=cpc', [
                'product_id' => $product->id,
                'quantity' => 1,
            ])
            ->assertOk();

        $this->assertSame('add_to_cart', $response->json('analytics_event.event'));
        $this->assertNotEmpty($response->json('analytics_event.ecommerce.event_id'));

        $this->assertDatabaseHas('marketing_event_outbox', [
            'provider' => 'tiktok',
            'event_name' => 'AddToCart',
            'status' => 'sent',
        ]);

        $this->assertDatabaseMissing('marketing_event_outbox', [
            'provider' => 'meta',
            'event_name' => 'AddToCart',
        ]);

        $this->assertDatabaseHas('analytics_events', [
            'event_name' => 'add_to_cart',
            'source' => 'tiktok',
            'channel' => 'tiktok_ads',
        ]);

        Http::assertSent(fn ($request): bool => $request['event_source'] === 'web'
            && $request['event_source_id'] === 'tiktok-pixel'
            && data_get($request->data(), 'data.0.event') === 'AddToCart'
            && data_get($request->data(), 'data.0.user.ttclid') === 'tt-click'
            && data_get($request->data(), 'data.0.user.ip') !== null
            && data_get($request->data(), 'data.0.user.user_agent') !== null
            && data_get($request->data(), 'data.0.properties.content_id') === (string) $product->id
            && str_contains((string) data_get($request->data(), 'data.0.properties.url'), 'ttclid=tt-click')
        );
    }

    public function test_tiktok_browser_pixel_uses_event_id_options_for_deduplication(): void
    {
        $this->enablePixelProvider('tiktok');
        $product = $this->makeProduct();

        $order = Order::query()->create([
            'order_number' => 'DM-TEST-TIKTOK',
            'status' => 'new',
            'payment_status' => 'unpaid',
            'payment_method' => 'cod',
            'delivery_method' => 'nova_poshta_branch',
            'customer_name' => 'Ірина Клименко',
            'customer_phone' => '+380931112233',
            'currency' => 'UAH',
            'subtotal_cents' => 32500,
            'delivery_price_cents' => 9000,
            'total_cents' => 41500,
            'source' => 'tiktok',
            'channel' => 'tiktok_ads',
            'attribution' => [
                'source' => 'tiktok',
                'channel' => 'tiktok_ads',
                'utm' => ['utm_source' => 'tiktok', 'utm_medium' => 'paid_social'],
                'click_ids' => ['ttclid' => 'tt-click'],
            ],
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => 'DM-TT',
            'price_cents' => 32500,
            'quantity' => 1,
            'total_cents' => 32500,
            'product_snapshot' => ['category_name' => 'Домашні капці'],
        ]);

        $this->get(route('checkout.thank-you', $order->order_number))
            ->assertOk()
            ->assertSee('"source":"tiktok"', false)
            ->assertSee('"channel":"tiktok_ads"', false)
            ->assertSee('"allowed":{"meta":false,"tiktok":true', false)
            ->assertSee('"test_event_code":"TEST123"', false)
            ->assertSee('const tikTokEventOptions = (eventId = null) => cleanObject({', false)
            ->assertSee('event_id: eventId', false)
            ->assertSee('window.ttq.track(mapped, properties, tikTokEventOptions(normalized.event_id));', false)
            ->assertSee("window.StorefrontAnalytics?.pushEcommerce?.('purchase'", false);
    }

    public function test_google_ads_purchase_sends_only_google_ads_conversion(): void
    {
        Cache::flush();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
                'expires_in' => 3600,
            ], 200),
            'https://googleads.googleapis.com/*' => Http::response([
                'results' => [['gclid' => 'google-click']],
            ], 200, ['request-id' => 'google-request-1']),
        ]);

        $this->enablePixelProvider('meta');
        $this->enablePixelProvider('tiktok');
        $this->enableGoogleAdsServer();
        $product = $this->makeProduct();

        $this->post(route('cart.items.store').'?gclid=google-click&utm_source=google&utm_medium=cpc', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect(route('cart.show'));

        $this->post(route('checkout.store'), [
            'customer_first_name' => 'Ірина',
            'customer_last_name' => 'Клименко',
            'customer_phone' => '+38 (093) 111-22-33',
            'customer_email' => 'iryna@example.com',
            'delivery_method' => 'nova_poshta_branch',
            'delivery_city' => 'Київ',
            'delivery_branch' => 'Відділення 12',
            'payment_method' => 'cod',
            'terms_accepted' => '1',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->assertSame('google', $order->source);
        $this->assertSame('google_ads', $order->channel);
        $this->assertSame('google-click', $order->click_ids['gclid'] ?? null);

        $this->assertDatabaseHas('marketing_event_outbox', [
            'provider' => 'google',
            'event_name' => 'conversion',
            'event_id' => 'order_'.$order->order_number,
            'status' => 'sent',
        ]);

        $this->assertDatabaseMissing('marketing_event_outbox', [
            'provider' => 'meta',
            'event_name' => 'Purchase',
        ]);

        $this->assertDatabaseMissing('marketing_event_outbox', [
            'provider' => 'tiktok',
            'event_name' => 'Purchase',
        ]);
    }

    public function test_thank_you_page_uses_order_attribution_for_browser_pixel_routing(): void
    {
        $this->enablePixelProvider('meta');
        $product = $this->makeProduct();

        $order = Order::query()->create([
            'order_number' => 'DM-TEST-META',
            'status' => 'new',
            'payment_status' => 'unpaid',
            'payment_method' => 'cod',
            'delivery_method' => 'nova_poshta_branch',
            'customer_name' => 'Ірина Клименко',
            'customer_phone' => '+380931112233',
            'currency' => 'UAH',
            'subtotal_cents' => 32500,
            'delivery_price_cents' => 9000,
            'total_cents' => 41500,
            'source' => 'meta',
            'channel' => 'meta_social',
            'attribution' => [
                'source' => 'meta',
                'channel' => 'meta_social',
                'utm' => [],
                'click_ids' => [],
            ],
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => 'DM-META',
            'price_cents' => 32500,
            'quantity' => 1,
            'total_cents' => 32500,
            'product_snapshot' => ['category_name' => 'Домашні капці'],
        ]);

        $this->get(route('checkout.thank-you', $order->order_number))
            ->assertOk()
            ->assertSee('"source":"meta"', false)
            ->assertSee('"channel":"meta_social"', false)
            ->assertSee('"allowed":{"meta":true', false)
            ->assertSee('"source_channel":"meta_social"', false)
            ->assertSee('"test_event_code":"TEST123"', false)
            ->assertSee('test_event_code: metaConfig.mode === \'test\' ? metaConfig.test_event_code : undefined', false)
            ->assertSee("window.StorefrontAnalytics?.pushEcommerce?.('purchase'", false);
    }

    public function test_meta_view_content_matches_selected_variant_and_browser_event_id(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $this->enablePixelProvider('meta');
        $product = $this->makeProduct();
        $product->update(['sku' => 'DM-75010', 'price_cents' => 135000]);
        $small = $product->variants()->create(['sku' => 'DM-75010-S', 'size' => 'S', 'price_cents' => 135000, 'stock_quantity' => 3, 'is_active' => true, 'sort_order' => 1]);
        $large = $product->variants()->create(['sku' => 'DM-75010-XL', 'size' => 'XL', 'price_cents' => 145000, 'stock_quantity' => 3, 'is_active' => true, 'sort_order' => 2]);
        $unavailable = $product->variants()->create(['sku' => 'DM-75010-M', 'size' => 'M', 'price_cents' => 139000, 'stock_quantity' => 0, 'is_active' => true, 'sort_order' => 0]);
        $path = '/catalog/domashni-kaptsi/domashni-kaptsi-welcome-home';
        $this->get($path)->assertOk();
        Http::assertNothingSent();

        foreach ([['DM-75010-S', $small], ['DM-75010-XL', $large], ['DM-75010-M', $unavailable], ['', $small], ['unknown', $small]] as [$requested, $expected]) {
            $query = http_build_query(['variant' => $requested, 'utm_source' => 'facebook', 'utm_medium' => 'social']);
            $response = $this->get($path.'?'.$query)->assertOk();
            preg_match('/<script type="application\/json" data-product-json>\s*(.*?)\s*<\/script>/s', $response->getContent(), $matches);
            $browser = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertEquals($expected->id, $browser['initial_variant_id']);
            $variant = collect($browser['variants'])->firstWhere('id', $browser['initial_variant_id']);
            $this->assertSame($expected->sku, $variant['sku']);
            $this->assertEquals($expected->price_cents, $variant['price_cents']);
            $event = \App\Models\MarketingEventOutbox::query()->where('provider', 'meta')->where('event_name', 'ViewContent')->where('event_id', $browser['view_item_event_id'])->firstOrFail();
            $this->assertSame('sent', $event->status);
            $custom = data_get($event->payload, 'event.custom_data');
            $this->assertSame([$variant['sku']], $custom['content_ids'], $requested);
            $this->assertSame($variant['sku'], $custom['contents'][0]['id']);
            $this->assertSame('product', $custom['content_type']);
            $this->assertSame('UAH', $custom['currency']);
            $this->assertEquals($variant['price_cents'] / 100, $custom['value']);
            $this->assertEquals($variant['price_cents'] / 100, $custom['contents'][0]['item_price']);
            Http::assertSent(fn ($request): bool => data_get($request->data(), 'data.0.event_id') === $browser['view_item_event_id']
                && data_get($request->data(), 'data.0.custom_data.content_ids') === [$variant['sku']]);
        }
        Http::assertSentCount(5);
    }

    public function test_meta_cart_checkout_and_purchase_keep_the_variant_sku(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $this->enablePixelProvider('meta');
        $product = $this->makeProduct();
        $product->update(['sku' => 'DM-75010', 'price_cents' => 135000]);
        $variant = $product->variants()->create(['sku' => 'DM-75010-XL', 'size' => 'XL', 'price_cents' => 145000, 'stock_quantity' => 3, 'is_active' => true]);
        $response = $this->postJson(route('cart.items.store').'?utm_source=facebook&utm_medium=social', [
            'product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 1,
        ])->assertOk();
        $this->assertSame($variant->sku, $response->json('analytics_event.ecommerce.items.0.item_id'));
        $this->assertEquals(1450, $response->json('analytics_event.ecommerce.value'));
        $cartEventId = $response->json('analytics_event.ecommerce.event_id');
        $checkout = $this->get(route('checkout.index'))->assertOk();
        $checkoutEventId = $checkout->viewData('beginCheckoutEventId');
        $this->post(route('checkout.store'), [
            'customer_first_name' => 'QA', 'customer_last_name' => 'Test',
            'customer_phone' => '+380930000001', 'customer_email' => 'qa@example.invalid',
            'delivery_method' => 'nova_poshta_branch', 'delivery_city' => 'Київ', 'delivery_branch' => 'Відділення 12',
            'payment_method' => 'cod', 'terms_accepted' => '1',
        ])->assertRedirect();
        $order = Order::query()->firstOrFail();
        $this->assertSame($variant->sku, $order->items()->firstOrFail()->sku);
        $this->assertSame('unpaid', $order->payment_status);
        $purchase = \App\Support\Storefront\EcommerceAnalytics::purchase($order);
        $this->assertSame($variant->sku, $purchase['items'][0]['item_id']);
        $this->assertEquals(1450, $purchase['value']);

        foreach (['AddToCart' => $cartEventId, 'InitiateCheckout' => $checkoutEventId, 'Purchase' => $purchase['event_id']] as $name => $id) {
            $event = \App\Models\MarketingEventOutbox::query()->where('provider', 'meta')->where('event_name', $name)->where('event_id', $id)->firstOrFail();
            $this->assertSame('sent', $event->status);
            $custom = data_get($event->payload, 'event.custom_data');
            $this->assertSame([$variant->sku], $custom['content_ids']);
            $this->assertSame($variant->sku, $custom['contents'][0]['id']);
            $this->assertEquals(1450, $custom['value']);
            $this->assertEquals(1450, $custom['contents'][0]['item_price']);
        }
        Http::assertSentCount(3);
    }

    private function enablePixelProvider(string $provider): void
    {
        $integration = MarketingIntegration::query()->create([
            'provider' => $provider,
            'status' => MarketingIntegration::STATUS_ACTIVE,
            'mode' => MarketingIntegration::MODE_TEST,
        ]);

        $integration->settings()->create([
            'settings' => [
                'send_client' => true,
                'send_server' => true,
                'pixel_id' => $provider.'-pixel',
                'test_event_code' => 'TEST123',
            ],
        ]);

        MarketingIntegrationCredential::query()->create([
            'marketing_integration_id' => $integration->id,
            'secret_type' => 'access_token',
            'secret_value' => $provider.'-token',
            'secret_last_four' => 'oken',
        ]);
    }

    private function enableGoogleAdsServer(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($key, $privateKey);

        $integration = MarketingIntegration::query()->create([
            'provider' => 'google',
            'status' => MarketingIntegration::STATUS_ACTIVE,
            'mode' => MarketingIntegration::MODE_PROD,
        ]);

        $integration->settings()->create([
            'settings' => [
                'send_client' => true,
                'send_server' => true,
                'measurement_id' => 'G-TEST',
                'ads_conversion_id' => 'AW-TEST',
                'ads_conversion_label' => 'label',
                'ads_api_customer_id' => '123-456-7890',
                'ads_api_conversion_action_id' => '9876543210',
            ],
        ]);

        MarketingIntegrationCredential::query()->create([
            'marketing_integration_id' => $integration->id,
            'secret_type' => 'ads_developer_token',
            'secret_value' => 'developer-token',
            'secret_last_four' => 'oken',
        ]);

        MarketingIntegrationCredential::query()->create([
            'marketing_integration_id' => $integration->id,
            'secret_type' => 'ads_service_account_json',
            'secret_value' => json_encode([
                'client_email' => 'service@dommood.test',
                'private_key' => $privateKey,
                'token_uri' => 'https://oauth2.googleapis.com/token',
            ], JSON_UNESCAPED_SLASHES),
            'secret_last_four' => 'json',
        ]);
    }

    private function makeProduct(): Product
    {
        $category = Category::query()->create([
            'name' => 'Домашні капці',
            'slug' => 'domashni-kaptsi',
            'is_active' => true,
        ]);

        return Product::query()->create([
            'primary_category_id' => $category->id,
            'name' => 'Домашні капці Welcome Home',
            'slug' => 'domashni-kaptsi-welcome-home',
            'status' => Product::STATUS_ACTIVE,
            'price_cents' => 32500,
            'old_price_cents' => 45000,
            'stock_status' => Product::STOCK_IN_STOCK,
            'published_at' => now()->subMinute(),
        ]);
    }
}
