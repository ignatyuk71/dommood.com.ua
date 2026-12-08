<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PajamaLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_renders_products_and_prices_without_loading_ad_tags(): void
    {
        $this->withoutVite();
        config(['services.google_analytics.measurement_id' => 'G-PREVIEW123']);

        $this->get('/lp/pizhamy')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('DomMood')
            ->assertSee('Муслін із сердечками')
            ->assertSee('Дрібна клітинка')
            ->assertDontSee('G-PREVIEW123')
            ->assertViewHas('models', fn (array $models) => count($models) === 4
                && collect($models)->every(fn (array $model) => ! $model['colors'][0]['available']))
            ->assertViewHas('landingAnalytics', fn (array $analytics) => count($analytics['items']) === 4);
    }

    public function test_order_tracks_attribution_is_idempotent_and_has_a_private_receipt(): void
    {
        $this->withoutVite();
        $this->makeCatalogVariant(120000);
        $cookie = config('session.cookie');
        $page = $this->get('/lp/pizhamy?utm_source=facebook&utm_medium=cpc&utm_campaign=pijamy-test&fbclid=local-click')
            ->assertOk();
        $this->withCookie($cookie, $page->getCookie($cookie)->getValue())->withCredentials();

        $payload = $this->payload();
        $response = $this->postJson('/lp/pizhamy/order', $payload)
            ->assertOk()
            ->assertJsonPath('is_test', true);
        $number = $response->json('order_number');
        $this->postJson('/lp/pizhamy/order', $payload)
            ->assertOk()
            ->assertJsonPath('order_number', $number);

        $order = Order::query()->with('items')->sole();
        $this->assertSame('meta_ads', $order->channel);
        $this->assertSame('pijamy-test', $order->utm_campaign);
        $this->assertSame('local-click', $order->click_ids['fbclid']);
        $this->assertSame('/lp/pizhamy', parse_url($order->landing_page_url, PHP_URL_PATH));
        $this->assertStringContainsString('utm_source=facebook', $order->landing_page_url);
        $this->assertTrue($order->attribution['is_test']);
        $this->assertSame('+380671234567', $order->customer_phone);
        $this->assertSame(120000, $order->total_cents);
        $this->assertSame('75035-M', $order->items->sole()->sku);
        $this->assertSame('M', $order->items->sole()->product_snapshot['size']);
        $this->assertDatabaseCount('order_status_histories', 1);
        $this->assertDatabaseCount('analytics_events', 0);

        $this->get($response->json('thank_you_url'))
            ->assertOk()
            ->assertSee('Дякуємо за замовлення')
            ->assertViewHas('landingConversion', fn (array $conversion) => $conversion['value'] === 1200.0);

        $this->app['session.store']->flush();
        $this->withCookie($cookie, Str::random(40))
            ->get($response->json('thank_you_url'))->assertNotFound();
    }

    public function test_real_variant_controls_order_price_and_availability(): void
    {
        $variant = $this->makeCatalogVariant(135050);
        $product = $variant->product;

        $this->postJson('/lp/pizhamy/order', $this->payload())
            ->assertOk();
        $this->assertDatabaseHas('order_items', [
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'sku' => '75035-M',
            'price_cents' => 135050,
        ]);

        $variant->update(['reserved_quantity' => 2]);
        $this->postJson('/lp/pizhamy/order', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sku');

        $this->postJson('/lp/pizhamy/order', array_replace($this->payload(), ['sku' => '75037']))
            ->assertUnprocessable()->assertJsonValidationErrors('sku');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_production_accepts_a_lead_without_recording_a_purchase(): void
    {
        $this->withoutVite();
        $this->makeCatalogVariant(145000);
        $this->app->instance('env', 'production');

        $cookie = config('session.cookie');
        $page = $this->get('/lp/pizhamy?utm_source=facebook&utm_medium=cpc')
            ->assertOk()->assertDontSee('Локальний перегляд')
            ->assertViewHas('landingPreview', false);
        $this->withCookie($cookie, $page->getCookie($cookie)->getValue())->withCredentials();
        $token = $this->app['session.store']->token();

        $response = $this->postJson('/lp/pizhamy/order', $this->payload(), ['X-CSRF-TOKEN' => $token])
            ->assertOk()->assertJsonPath('is_test', false);
        $order = Order::query()->sole();
        $this->assertSame(145000, $order->total_cents);
        $this->assertFalse($order->attribution['is_test']);
        $this->assertSame('meta_ads', $order->channel);
        $this->assertDatabaseCount('analytics_events', 0);
        $this->assertDatabaseCount('marketing_event_outbox', 0);

        $this->get($response->json('thank_you_url'))->assertOk()
            ->assertViewHas('landingConversion', fn (array $conversion) => $conversion['is_preview'] === false)
            ->assertDontSee('Тестове замовлення');
        $this->get(route('checkout.thank-you', $order->order_number))->assertNotFound();
    }

    public function test_landing_can_be_disabled_by_configuration(): void
    {
        config(['pajama-landing.enabled' => false]);

        $this->get('/lp/pizhamy')->assertNotFound();
        $this->postJson('/lp/pizhamy/order', $this->payload())->assertNotFound();
    }

    private function makeCatalogVariant(int $price): ProductVariant
    {
        $product = Product::query()->create([
            'name' => 'Піжама у дрібну клітинку',
            'slug' => 'pizhama-u-dribnu-klitynku',
            'price_cents' => 130000,
            'sku' => '75035',
            'status' => Product::STATUS_ACTIVE,
            'stock_status' => Product::STOCK_IN_STOCK,
            'published_at' => now()->subDay(),
        ]);

        return $product->variants()->create([
            'sku' => '75035-M',
            'name' => 'Блакитний · M',
            'size' => 'M',
            'price_cents' => $price,
            'stock_quantity' => 2,
            'reserved_quantity' => 1,
            'is_active' => true,
        ]);
    }

    private function payload(): array
    {
        return [
            'model' => 'gingham',
            'sku' => '75035',
            'size' => 'M',
            'name' => 'Тестове Ім’я',
            'phone' => '067 123 45 67',
            'request_id' => (string) Str::uuid(),
        ];
    }
}
