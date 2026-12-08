<?php

use App\Http\Controllers\Account\DashboardController as AccountDashboardController;
use App\Http\Controllers\FeedExportController;
use App\Http\Controllers\Payment\LiqPayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShippingLookupController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CatalogController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\PageController;
use App\Http\Controllers\Storefront\PajamaLandingController;
use App\Http\Controllers\Storefront\SitemapController;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', function () {
    $lines = config('seo.noindex_site')
        ? [
            'User-agent: *',
            'Disallow: /',
        ]
        : [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /cart',
            'Disallow: /checkout',
            'Disallow: /catalog/*/filter/',
            'Disallow: /*?*categories%5B',
            'Disallow: /*?*categories[',
            'Sitemap: '.url('/sitemap.xml'),
        ];

    return response(implode("\n", $lines)."\n", 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
    ]);
})->name('robots');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::get('/', HomeController::class)->name('home');
Route::redirect('/bezkoshtovne-povernennia', '/bezkoshtovne-povernennia-novoiu-poshtoiu', 301);
Route::redirect('/bezkoshtovne-povernennia/', '/bezkoshtovne-povernennia-novoiu-poshtoiu', 301);
Route::redirect('/obmin-ta-povernennia', '/obmin-ta-povernennya', 301);
Route::redirect('/obmin-ta-povernennia/', '/obmin-ta-povernennya', 301);
Route::redirect('/uhoda-korystuvacha-oferta', '/uhoda-korystuvacha', 301);
Route::redirect('/uhoda-korystuvacha-oferta/', '/uhoda-korystuvacha', 301);
Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/catalog/{categorySlug}/filter/{filterSegments?}', [CatalogController::class, 'index'])
    ->where('filterSegments', '.*')
    ->name('catalog.category.filter');
Route::get('/catalog/{categorySlug}', [CatalogController::class, 'index'])->name('catalog.category');
Route::post('/catalog/{categorySlug}/{productSlug}/reviews', [CatalogController::class, 'storeReview'])
    ->middleware('throttle:10,1')
    ->name('catalog.product.reviews.store');
Route::get('/catalog/{categorySlug}/{productSlug}', [CatalogController::class, 'show'])->name('catalog.product');

Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
Route::get('/cart/drawer', [CartController::class, 'drawer'])->name('cart.drawer');
Route::post('/cart/items', [CartController::class, 'store'])->name('cart.items.store');
Route::patch('/cart/items/{item}', [CartController::class, 'update'])->name('cart.items.update');
Route::delete('/cart/items/{item}', [CartController::class, 'destroy'])->name('cart.items.destroy');
Route::post('/cart/promocode', [CartController::class, 'applyPromocode'])->name('cart.promocode.apply');
Route::delete('/cart/promocode', [CartController::class, 'clearPromocode'])->name('cart.promocode.clear');

Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('/checkout/thank-you/{orderNumber}', [CheckoutController::class, 'thankYou'])->name('checkout.thank-you');

Route::prefix('lp/pizhamy')->name('landing.pajamas')->controller(PajamaLandingController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::post('/order', 'store')->middleware('throttle:10,1')->block(10, 10)->name('.order');
    Route::get('/dyakuyemo/{orderNumber}', 'thanks')->where('orderNumber', 'DM-LP-[A-F0-9]{24}')->name('.thanks');
});

Route::get('/feeds/google-merchant.xml', [FeedExportController::class, 'googleMerchant'])
    ->name('feeds.google-merchant');
Route::get('/feeds/meta-catalog.csv', [FeedExportController::class, 'metaCatalog'])
    ->name('feeds.meta-catalog');
Route::get('/feeds/tiktok-catalog.csv', [FeedExportController::class, 'tiktokCatalog'])
    ->name('feeds.tiktok-catalog');

Route::post('/payments/liqpay/callback', [LiqPayController::class, 'callback'])
    ->name('payments.liqpay.callback');
Route::match(['get', 'post'], '/payments/liqpay/result', [LiqPayController::class, 'result'])
    ->name('payments.liqpay.result');

Route::prefix('shipping/nova-poshta')
    ->name('shipping.nova-poshta.')
    ->middleware('throttle:60,1')
    ->group(function (): void {
        Route::get('cities', [ShippingLookupController::class, 'novaPoshtaCities'])->name('cities');
        Route::get('warehouses', [ShippingLookupController::class, 'novaPoshtaWarehouses'])->name('warehouses');
        Route::post('price', [ShippingLookupController::class, 'novaPoshtaPrice'])->name('price');
    });

Route::middleware(['auth', 'verified'])
    ->prefix('account')
    ->name('account.')
    ->group(function (): void {
        Route::get('/', AccountDashboardController::class)->name('dashboard');
    });

Route::middleware('auth')->group(function (): void {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '^(?!admin$|dashboard$|login$|register$|forgot-password$|reset-password$|verify-email$|confirm-password$|catalog$|account$|profile$|cart$|checkout$|feeds$|payments$|shipping$)[A-Za-z0-9-]+$')
    ->name('pages.show');

Route::get('/{slug}/', [PageController::class, 'show'])
    ->where('slug', '^(?!admin$|dashboard$|login$|register$|forgot-password$|reset-password$|verify-email$|confirm-password$|catalog$|account$|profile$|cart$|checkout$|feeds$|payments$|shipping$)[A-Za-z0-9-]+$');
