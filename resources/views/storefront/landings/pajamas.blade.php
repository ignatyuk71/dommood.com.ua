<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="{{ $page['description'] }}">
    <meta name="theme-color" content="#29277f">
    <title>{{ $page['title'] }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preload" as="image" href="{{ $page['hero'] }}">
    @vite(['resources/css/storefront.css', 'resources/css/landing-pajamas.css', 'resources/js/landing-pajamas.js'])
    @include('storefront.partials.google-analytics', ['initializeAnalyticsOnLoad' => true])
</head>
<body class="pajama-landing">
    @php
        $links = $information['links'];
        $money = static function ($amount): string {
            return $amount === null
                ? 'Ціну уточнюємо'
                : number_format((float) $amount, floor((float) $amount) === (float) $amount ? 0 : 2, ',', ' ').' грн';
        };
    @endphp
    <a class="skip-link" href="#models">Перейти до моделей</a>
    <svg class="icon-sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <symbol id="lp-chevron" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7Z"/></symbol>
        <symbol id="lp-zoom" viewBox="0 0 24 24"><path d="m15 15 5 5M10 17a7 7 0 1 1 0-14 7 7 0 0 1 0 14Zm-3-7h6m-3-3v6"/></symbol>
        <symbol id="lp-close" viewBox="0 0 24 24"><path d="m6 6 12 12M18 6 6 18"/></symbol>
        <symbol id="lp-play" viewBox="0 0 24 24"><path d="m8 5 11 7-11 7Z"/></symbol>
        <symbol id="lp-ruler" viewBox="0 0 24 24"><path d="m3 16 13-13 5 5L8 21ZM7 12l2 2m2-6 2 2"/></symbol>
    </svg>
    <header class="landing-header">
        <div class="container landing-header__inner">
            <a class="landing-brand" href="#top">
                <img src="{{ asset('brand/dom-mood-wordmark-black.webp') }}" width="164" height="27" alt="DomMood">
                @if($landingPreview)<span class="preview-badge">Локальний перегляд</span>@endif
            </a>
            <nav aria-label="Навігація лендінгу">
                <a href="#models">Моделі</a>
                <a href="#size-help">Як обрати розмір</a>
                <a href="#how-to-order">Як замовити</a>
            </nav>
            <a class="btn btn-brand header-cta" href="#models">Обрати піжаму</a>
        </div>
    </header>
    <main id="top">
        <section class="landing-hero" aria-labelledby="hero-title">
            <img class="landing-hero__photo" src="{{ $page['hero'] }}" width="{{ $page['hero_width'] }}" height="{{ $page['hero_height'] }}" alt="Молочна муслінова піжама з червоними сердечками" fetchpriority="high">
            <div class="container landing-hero__inner">
                <div class="landing-hero__copy">
                    <p class="eyebrow">Жіночі піжами DomMood</p>
                    <h1 id="hero-title">Затишок починається<br>з улюбленої піжами</h1>
                    <p class="hero-description">Муслін із сердечками та три моделі в клітинку. Знайдіть свій розмір.</p>
                    <a href="#models" class="btn btn-brand btn-lg">Обрати піжаму</a>
                </div>
            </div>
        </section>

        <div id="pajama-landing-app">
            <section id="models" class="container landing-section" aria-labelledby="models-title">
                <div class="section-heading">
                    <h2 id="models-title">Оберіть свою піжаму</h2>
                    <p>Порівняйте чотири моделі й виберіть розмір.</p>
                </div>
                <nav class="model-shortcuts" aria-label="Швидкий вибір піжами">
                    @foreach($models as $model)
                        <a href="#model-{{ $model['id'] }}">
                            <img src="{{ $model['colors'][0]['images'][0]['thumb'] }}" alt="" width="180" height="180" loading="lazy">
                            <span>{{ $model['short_title'] ?? $model['title'] }}</span>
                        </a>
                    @endforeach
                </nav>
                <div class="product-grid">
                    @foreach($models as $model)
                        @php($color = $model['colors'][0])
                        <article id="model-{{ $model['id'] }}" class="product-card">
                            <img class="product-photo" src="{{ $color['images'][0]['src'] }}" alt="{{ $model['title'] }} — {{ $color['label'] }}" width="{{ $color['images'][0]['width'] }}" height="{{ $color['images'][0]['height'] }}" loading="lazy">
                            <div class="product-title-row"><h3>{{ $model['title'] }}</h3></div>
                            <div class="product-card-meta"><p class="product-sku">Арт. {{ $color['sku'] }}</p></div>
                            <div class="product-pricing">
                                <span class="product-price">{{ $money($color['price']) }}</span>
                                @if($color['original_price'])
                                    <del class="original-price" aria-label="Звичайна ціна">{{ $money($color['original_price']) }}</del>
                                @endif
                                @if($color['discount_percent'])
                                    <span class="discount-badge">−{{ $color['discount_percent'] }}%</span>
                                @endif
                            </div>
                            @if(!empty($color['product_url']))
                                <a href="{{ $color['product_url'] }}" class="product-catalog-link">Сторінка товару</a>
                            @endif
                            <p class="product-description">{{ $model['description'] }}</p>
                            @if(!empty($model['specifications']))
                                <details class="product-specifications">
                                    <summary>Характеристики та догляд</summary>
                                    <dl>
                                        @foreach($model['specifications'] as $spec)
                                            <dt>{{ $spec['label'] }}</dt>
                                            <dd>{{ $spec['value'] }}</dd>
                                        @endforeach
                                    </dl>
                                </details>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
            <section id="size-help" class="container landing-section" aria-labelledby="fit-guide-title">
                <h2 id="fit-guide-title">Як обрати розмір</h2>
                <p>Порівняйте заміри зі зручною піжамою схожого крою. У сітці наведено заміри готового виробу.</p>
            </section>
            <section id="how-to-order" class="container landing-section" aria-labelledby="how-title">
                <h2 id="how-title">Як замовити</h2>
                <p>Оберіть піжаму та розмір і залиште ім’я та телефон. Менеджер підтвердить замовлення й уточнить доставку.</p>
            </section>
        </div>
        <noscript><p class="container">Для галереї й оформлення замовлення увімкніть JavaScript або <a href="{{ route('home') }}">перейдіть до магазину</a>.</p></noscript>

        <section class="store-band">
            <div class="container store-band__inner">
                <h2>Більше моделей у каталозі DomMood</h2>
                <a href="{{ $page['catalog_url'] ?? route('home') }}" class="btn btn-outline-brand">Перейти до магазину</a>
            </div>
        </section>
    </main>
    <footer class="landing-footer container">
        <a class="landing-brand" href="#top">
            <img src="{{ asset('brand/dom-mood-wordmark-black.webp') }}" width="164" height="27" alt="DomMood">
        </a>
        <nav aria-label="Інформація про магазин">
            <a href="{{ $links['contacts'] }}">Контакти</a>
            <a href="{{ $links['delivery'] }}">Доставка й оплата</a>
            <a href="{{ $links['returns'] }}">Обмін та повернення</a>
            <a href="{{ $links['privacy'] }}">Політика конфіденційності</a>
        </nav>
    </footer>
    <script type="application/json" id="pajama-landing-data">{!! \Illuminate\Support\Js::encode([
        'models' => $models,
        'endpoint' => route('landing.pajamas.order'),
        'reviews' => $page['reviews'],
        'faq' => $page['faq'],
        'information' => $information,
        'analytics' => $landingAnalytics ?? [],
        'csrf' => csrf_token(),
        'requestId' => (string) \Illuminate\Support\Str::uuid(),
    ]) !!}</script>
</body>
</html>
