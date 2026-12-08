<?php

namespace App\Services\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;

class PajamaLandingCatalog
{
    public function models(): array
    {
        $models = config('pajama-landing.models', []);
        $skus = collect($models)->pluck('colors')->flatten(1)->pluck('sku');
        $products = Product::query()->active()->whereIn('sku', $skus)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->with([
                'primaryCategory:id,slug,is_active',
                'variants' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id'),
                'sizeChart' => fn ($query) => $query->active(),
            ])->get()->keyBy('sku');

        return array_map(function (array $model) use ($products): array {
            $model['colors'] = array_map(fn (array $color): array => $this->color(
                $color,
                $model['size_guide'] ?? null,
                $products->get($color['sku']),
            ), $model['colors']);

            return $model;
        }, $models);
    }

    public function selection(string $modelId, string $sku): ?array
    {
        $model = collect($this->models())->firstWhere('id', '===', $modelId);
        $color = collect($model['colors'] ?? [])->firstWhere('sku', '===', $sku);

        return $color ? ['model' => $model, 'color' => $color] : null;
    }

    private function color(array $color, ?array $guide, ?Product $product): array
    {
        $sku = $color['sku'];
        $guide = $guide && in_array($sku, $guide['skus'], true) ? $guide : null;
        $chart = $product?->sizeChart?->content_json;

        // Схема з макета відповідає певним замірам і ховається, якщо сітка в каталозі змінилась.
        if ($guide && ($chart['rows'] ?? null) !== $guide['rows']) {
            $guide = null;
        }

        $sizes = $product?->variants
            ->filter(fn (ProductVariant $variant) => trim((string) $variant->size) !== '')
            ->map(function (ProductVariant $variant) use ($product, $sku): array {
                $availableStock = max(0, $variant->stock_quantity - $variant->reserved_quantity);

                return [
                    'label' => trim($variant->size),
                    'variant_id' => $variant->id,
                    'variant_sku' => $variant->sku ?: $sku,
                    'available' => $product->stock_status !== Product::STOCK_OUT_OF_STOCK && $availableStock > 0,
                ] + $this->pricing(
                    $variant->price_cents ?? $product->price_cents,
                    $variant->old_price_cents ?? $product->old_price_cents,
                );
            })
            ->groupBy(fn (array $size) => mb_strtolower($size['label']))
            ->map(fn ($choices) => $choices->firstWhere('available', true) ?? $choices->first())
            ->values()
            ->all() ?? [];

        $media = config('pajama-media.products.'.$sku);

        return array_merge($color, $this->pricing($product?->price_cents, $product?->old_price_cents), [
            'images' => $media['images'],
            'video' => $media['video'],
            'product_id' => $product?->id,
            'product_url' => $product?->primaryCategory?->is_active ? route('catalog.product', [
                'categorySlug' => $product->primaryCategory->slug,
                'productSlug' => $product->slug,
            ]) : null,
            'available' => collect($sizes)->contains('available', true),
            'sizes' => $sizes,
            'size_guide' => $guide,
            'size_chart' => $chart,
        ]);
    }

    private function pricing(?int $priceCents, ?int $originalCents): array
    {
        $originalCents = $priceCents !== null && $originalCents > $priceCents ? $originalCents : null;

        return [
            'price_cents' => $priceCents,
            'price' => $priceCents !== null ? $priceCents / 100 : null,
            'original_price_cents' => $originalCents,
            'original_price' => $originalCents !== null ? $originalCents / 100 : null,
            'discount_percent' => $originalCents ? intdiv(($originalCents - $priceCents) * 100, $originalCents) : null,
        ];
    }
}
