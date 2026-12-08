<?php

namespace App\Services\Storefront;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PajamaLandingOrderService
{
    public function number(Request $request, string $requestId): string
    {
        $key = $request->session()->getId().':'.strtolower($requestId);

        return 'DM-LP-'.strtoupper(substr(hash_hmac('sha256', $key, config('app.key')), 0, 24));
    }

    public function create(
        Request $request,
        string $number,
        array $data,
        array $selection,
        array $size,
        array $attribution,
    ): Order {
        $model = $selection['model'];
        $color = $selection['color'];
        $price = $size['price_cents'];
        $phone = '+'.$data['phone'];
        $attribution['landing_page'] = 'pajamas';
        $attribution['is_test'] = ! app()->isProduction();

        $comment = 'Лендінг піжам. Підтвердження, доставка й оплата узгоджуються телефоном.';
        if ($attribution['is_test']) {
            $comment = '[ТЕСТ] '.$comment;
        }
        if (filled($data['comment'] ?? null)) {
            $comment .= "\n".$data['comment'];
        }

        return DB::transaction(function () use ($request, $number, $data, $model, $color, $size, $price, $phone, $attribution, $comment): Order {
            // Унікальний номер замовлення захищає від дубля навіть після повторного запиту.
            $order = Order::query()->firstOrCreate(['order_number' => $number], [
                'status' => 'new',
                'payment_status' => 'unpaid',
                'customer_name' => $data['name'],
                'customer_phone' => $phone,
                'delivery_recipient_name' => $data['name'],
                'delivery_recipient_phone' => $phone,
                'currency' => 'UAH',
                'subtotal_cents' => $price,
                'total_cents' => $price,
                'comment' => $comment,
                'source' => $attribution['source'],
                'channel' => $attribution['channel'],
                'utm_source' => $attribution['utm']['utm_source'] ?? null,
                'utm_medium' => $attribution['utm']['utm_medium'] ?? null,
                'utm_campaign' => $attribution['utm']['utm_campaign'] ?? null,
                'utm_content' => $attribution['utm']['utm_content'] ?? null,
                'utm_term' => $attribution['utm']['utm_term'] ?? null,
                'click_ids' => $attribution['click_ids'],
                'attribution' => $attribution,
                'landing_page_url' => Str::limit($request->session()->get('pajama_landing.entry_url', route('landing.pajamas')), 255, ''),
                'referrer_url' => isset($attribution['touch']['entry_referrer'])
                    ? Str::limit($attribution['touch']['entry_referrer'], 255, '')
                    : null,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            if ($order->wasRecentlyCreated) {
                $order->items()->create([
                    'product_id' => $color['product_id'],
                    'product_variant_id' => $size['variant_id'],
                    'product_name' => $model['title'],
                    'variant_name' => $color['label'].' · '.$size['label'],
                    'sku' => ($size['variant_sku'] ?? null) ?: $color['sku'],
                    'price_cents' => $price,
                    'quantity' => 1,
                    'total_cents' => $price,
                    'product_snapshot' => [
                        'image_url' => url($color['images'][0]['src']),
                        'category_name' => 'Піжами',
                        'catalog_sku' => $color['sku'],
                        'color' => $color['label'],
                        'size' => $size['label'],
                    ],
                ]);
                $order->statusHistories()->create(['to_status' => 'new', 'comment' => $attribution['is_test'] ? 'Тестове замовлення з лендінгу піжам.' : 'Заявку отримано з лендінгу піжам.']);
            }

            return $order;
        });
    }
}
