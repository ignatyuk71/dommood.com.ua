<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\Marketing\StorefrontAnalyticsConfig;
use App\Services\SiteSettingsService;
use App\Services\Storefront\DeliveryPolicyService;
use App\Services\Storefront\PajamaLandingCatalog;
use App\Services\Storefront\PajamaLandingOrderService;
use App\Support\Marketing\MarketingSourceRouter;
use App\Support\Storefront\EcommerceAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class PajamaLandingController extends Controller
{
    public function __construct(
        private readonly PajamaLandingCatalog $catalog,
        private readonly PajamaLandingOrderService $orders,
        private readonly MarketingSourceRouter $sourceRouter,
        private readonly StorefrontAnalyticsConfig $analyticsConfig,
    ) {}

    public function show(Request $request, SiteSettingsService $settings, DeliveryPolicyService $delivery): Response
    {
        abort_unless(config('pajama-landing.enabled', true), 404);
        $attribution = $this->sourceRouter->capture($request);
        $request->session()->put('pajama_landing.entry_url', $request->fullUrl());

        $models = $this->catalog->models();
        $store = $settings->get('store');

        return $this->landingResponse($request, 'storefront.landings.pajamas', [
            'page' => config('pajama-landing'),
            'models' => $models,
            'landingAnalytics' => $this->listAnalytics($models),
            'information' => [
                'free_threshold' => $delivery->freeShippingThresholdCents() / 100,
                'payment_methods' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')
                    ->get(['name', 'description'])->map(fn (PaymentMethod $method) => [
                        'title' => $method->name,
                        'text' => $method->description,
                    ])->all(),
                'phone' => $store['support_phone'] ?? '',
                'links' => [
                    'delivery' => url('/oplata-i-dostavka'),
                    'returns' => url('/obmin-ta-povernennya'),
                    'contacts' => url('/kontakty'),
                    'privacy' => url('/polityka-konfidentsiinosti'),
                ],
            ],
        ], $attribution);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(config('pajama-landing.enabled', true), 404);
        if ($request->filled('company')) {
            return response()->json(['message' => 'Дякуємо! Заявку отримано.']);
        }

        $phone = $request->input('phone');
        if (is_string($phone) && strlen($phone) <= 32) {
            $digits = preg_replace('/\D+/', '', $phone);
            $request->merge(['phone' => match (strlen($digits)) {
                9 => '380'.$digits,
                10 => str_starts_with($digits, '0') ? '38'.$digits : $digits,
                default => $digits,
            }]);
        }

        $data = $request->validate([
            'model' => ['required', 'string', 'max:50'],
            'sku' => ['required', 'string', 'max:50'],
            'size' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^380\d{9}$/'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'request_id' => ['required', 'uuid'],
        ], [
            'size.required' => 'Оберіть розмір.',
            'name.required' => 'Вкажіть ім’я та прізвище.',
            'phone.required' => 'Вкажіть номер телефону.',
            'phone.regex' => 'Вкажіть український номер телефону, наприклад 067 123 45 67.',
        ]);

        $number = $this->orders->number($request, $data['request_id']);
        $order = Order::query()->where('order_number', $number)->first();

        if (! $order) {
            $selection = $this->catalog->selection($data['model'], $data['sku']);
            if (! ($selection['color']['available'] ?? false)) {
                throw ValidationException::withMessages(['sku' => 'Обрана модель або колір недоступні.']);
            }

            $size = collect($selection['color']['sizes'])
                ->first(fn (array $size): bool => $size['label'] === $data['size'] && $size['available'] && $size['price'] !== null);
            if (! $size) {
                throw ValidationException::withMessages(['size' => 'Обраний розмір недоступний.']);
            }

            $order = $this->orders->create($request, $number, $data, $selection, $size, $this->sourceRouter->capture($request));
        }

        $submitted = $request->session()->get('pajama_landing.submitted', []);
        $submitted[$number] = true;
        $request->session()->put('pajama_landing.submitted', array_slice($submitted, -20, null, true));

        $isTest = (bool) data_get($order->attribution, 'is_test');

        return response()->json([
            'order_number' => $order->order_number,
            'is_test' => $isTest,
            'thank_you_url' => route('landing.pajamas.thanks', $order->order_number),
            'message' => $isTest ? 'Тестове замовлення збережено в DomMood.' : 'Заявку отримано. Менеджер зв’яжеться з вами.',
        ]);
    }

    public function thanks(Request $request, string $orderNumber): Response
    {
        abort_unless(config('pajama-landing.enabled', true), 404);
        abort_unless($request->session()->get('pajama_landing.submitted.'.$orderNumber), 404);

        $order = Order::query()->with('items')->where('order_number', $orderNumber)->firstOrFail();
        abort_unless(data_get($order->attribution, 'landing_page') === 'pajamas', 404);

        $receipt = EcommerceAnalytics::purchase($order);

        return $this->landingResponse($request, 'storefront.landings.pajamas-thanks', [
            'order' => $order,
            'landingConversion' => [
                'event_id' => 'pajamas_lead_'.$order->order_number,
                'is_preview' => (bool) data_get($order->attribution, 'is_test'),
                'currency' => $receipt['currency'],
                'value' => $receipt['value'],
                'items' => $receipt['items'],
            ],
        ], $order->attribution);
    }

    private function listAnalytics(array $models): array
    {
        $colors = collect($models)->flatMap(
            fn (array $model) => collect($model['colors'])->map(fn (array $color) => [
                'sku' => $color['sku'],
                'name' => $model['title'].' — '.$color['label'],
                'variant_name' => $color['label'],
                'category_name' => 'Піжами',
                'price_cents' => $color['price_cents'] ?? (int) round(($color['price'] ?? 0) * 100),
            ])
        );

        return [
            'is_preview' => ! app()->isProduction(),
            'item_list_id' => 'pajamas',
            'item_list_name' => 'Лендінг піжам',
            'currency' => 'UAH',
            'items' => $colors->values()->map(
                fn (array $item, int $index) => EcommerceAnalytics::cartItem($item, $index)
            )->all(),
        ];
    }

    private function landingResponse(Request $request, string $view, array $data, array $attribution): Response
    {
        $isPreview = ! app()->isProduction();
        $analytics = $isPreview ? [] : $this->analyticsConfig->storefront($request, $attribution);

        return response()->view($view, $data + [
            'landingPreview' => $isPreview,
            'storefrontAnalyticsConfig' => array_intersect_key($analytics, array_flip(['google', 'routing'])),
        ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store');
    }
}
