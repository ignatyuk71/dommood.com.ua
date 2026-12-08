<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="same-origin">
    <meta name="theme-color" content="#29277f">
    <title>Дякуємо за замовлення №{{ $order->order_number }} — DomMood</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/storefront.css', 'resources/css/landing-pajamas.css'])
    @if(!empty($landingConversion))
        @vite('resources/js/landing-pajamas.js')
    @endif
    @include('storefront.partials.google-analytics', ['initializeAnalyticsOnLoad' => true])
</head>
<body class="pajama-landing pajama-thanks">
    @php
        $currency = $order->currency === 'UAH' ? 'грн' : $order->currency;
        $money = static fn (int $cents): string => number_format($cents / 100, $cents % 100 ? 2 : 0, ',', ' ').' '.$currency;
    @endphp
    <header class="landing-header">
        <div class="container landing-header__inner">
            <a class="landing-brand" href="{{ route('landing.pajamas') }}">
                <img src="{{ asset('brand/dom-mood-wordmark-black.webp') }}" width="164" height="27" alt="DomMood">
                @if($landingPreview)<span class="preview-badge">Локальний перегляд</span>@endif
            </a>
            <a class="thanks-back" href="{{ route('landing.pajamas') }}#models">До піжам</a>
        </div>
    </header>
    <main class="thanks-main container" aria-labelledby="thanks-title">
        <div class="thanks-intro">
            <div class="thanks-check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <p class="eyebrow">Замовлення №{{ $order->order_number }}</p>
            <h1 id="thanks-title">Дякуємо за замовлення!</h1>
            <p>Менеджер зателефонує, щоб підтвердити замовлення та узгодити доставку й оплату.</p>
        </div>
        <div class="thanks-grid">
            <section class="thanks-card" aria-labelledby="thanks-order-title">
                <h2 id="thanks-order-title">Ви замовили</h2>
                @foreach($order->items as $item)
                    @php($snapshot = $item->product_snapshot ?? [])
                    <article class="thanks-item">
                        @if(!empty($snapshot['image_url']))
                            <img src="{{ $snapshot['image_url'] }}" alt="{{ $item->product_name }}" width="240" height="300">
                        @endif
                        <div class="thanks-item__details">
                            <h3>{{ $item->product_name }}</h3>
                            <dl>
                                @if(!empty($snapshot['color']))
                                    <div><dt>Колір</dt><dd>{{ $snapshot['color'] }}</dd></div>
                                @endif
                                @if(!empty($snapshot['size']))
                                    <div><dt>Розмір</dt><dd>{{ $snapshot['size'] }}</dd></div>
                                @elseif($item->variant_name && empty($snapshot['color']))
                                    <div><dt>Варіант</dt><dd>{{ $item->variant_name }}</dd></div>
                                @endif
                                <div><dt>Кількість</dt><dd>{{ $item->quantity }} шт.</dd></div>
                            </dl>
                            <p class="thanks-item__price">{{ $money($item->total_cents) }}</p>
                        </div>
                    </article>
                @endforeach
                <div class="thanks-total"><span>Сума замовлення</span><strong>{{ $money($order->total_cents) }}</strong></div>
                <p class="thanks-delivery-note">Доставку та спосіб оплати узгодимо під час дзвінка.</p>
            </section>
            <section class="thanks-card thanks-next" aria-labelledby="thanks-next-title">
                <h2 id="thanks-next-title">Що далі?</h2>
                @if($order->customer_phone)
                    <div class="thanks-contact"><span>Номер, який ви вказали для дзвінка</span><strong>{{ $order->customer_phone }}</strong></div>
                @endif
                <p>Під час дзвінка допоможемо звірити заміри, якщо ви сумніваєтесь щодо розміру.</p>
                <a class="btn btn-brand thanks-continue" href="{{ route('landing.pajamas') }}#models">Повернутися до піжам</a>
                <a class="thanks-store" href="{{ route('home') }}">Переглянути весь магазин</a>
            </section>
        </div>
        @if($landingPreview)<p class="thanks-preview">Це тестове замовлення, збережене в локальній базі DomMood.</p>@endif
    </main>
    <footer class="thanks-footer container">
        <a href="{{ url('/kontakty') }}">Контакти</a>
        <a href="{{ url('/polityka-konfidentsiinosti') }}">Політика конфіденційності</a>
    </footer>
    @if(!empty($landingConversion))
        <script type="application/json" id="pajama-landing-conversion">{!! \Illuminate\Support\Js::encode($landingConversion) !!}</script>
    @endif
</body>
</html>
