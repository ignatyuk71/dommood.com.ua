<?php

use App\Services\Media\ProductImageOptimizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    private const CATEGORY_SLUG = 'zhinochi-pizhamy';

    private const SOURCE_MEDIA = 'images/landings/pajamas';

    private const MEDIA_PREFIX = 'products/pajamas/2026-12-08';

    public function up(): void
    {
        // Тести storefront створюють власні товарні фікстури.
        if (app()->environment('testing')) {
            return;
        }

        $snapshot = file_get_contents(database_path('data/pajama-catalog-2026-12-08.json'));
        $items = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        $photos = [];

        foreach ($items as $sku => $item) {
            $photos[$sku] = $this->photos((string) $sku);
        }

        DB::transaction(function () use ($items, $photos): void {
            $categoryId = DB::table('categories')->where('slug', self::CATEGORY_SLUG)
                ->where('is_active', true)->whereNull('deleted_at')->lockForUpdate()->value('id');

            if ($categoryId === null) {
                throw new RuntimeException('Категорія жіночих піжам DomMood відсутня або неактивна.');
            }

            $products = DB::table('products')->whereIn('sku', array_map('strval', array_keys($items)))
                ->lockForUpdate()->get()->keyBy('sku');
            foreach ($items as $sku => $item) {
                $this->verifyExistingCatalog((string) $sku, $item, $products->get($sku));
            }

            foreach ($items as $sku => $item) {
                $product = $products->get($sku);
                $product ??= $this->insertProduct((string) $sku, $item, (int) $categoryId);
                $this->addPhotos((string) $sku, $product, $photos[$sku]);
            }
        });
    }

    public function down(): void
    {
        // Зберігаємо товари, залишки, медіа та посилання з уже оформлених замовлень.
    }

    private function photos(string $sku): array
    {
        $paths = glob(public_path(self::SOURCE_MEDIA.'/'.$sku.'/photo-*.webp')) ?: [];
        $paths = array_filter($paths, static fn (string $path): bool => preg_match('/^photo-\d{2}\.webp$/D', basename($path)) === 1);
        natsort($paths);
        $paths = array_values($paths);

        if (! $paths || basename($paths[0]) !== 'photo-01.webp') {
            throw new RuntimeException('Відсутнє основне фото піжами '.$sku.'.');
        }

        foreach ($paths as $path) {
            if (! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException('Не вдалося прочитати фото піжами '.$sku.': '.basename($path));
            }
        }

        return $paths;
    }

    private function verifyExistingCatalog(string $sku, array $item, ?object $product): void
    {
        if ($product?->deleted_at !== null) {
            throw new RuntimeException('Товар '.$sku.' видалено. Перевірте артикул перед імпортом.');
        }

        if ($product === null && DB::table('products')->where('slug', $item['slug'])->exists()) {
            throw new RuntimeException('Адреса товару '.$item['slug'].' вже належить іншому артикулу.');
        }

        $variants = DB::table('product_variants')->whereIn('sku', array_column($item['variants'], 'sku'))
            ->lockForUpdate()->get()->keyBy('sku');

        foreach ($item['variants'] as $entry) {
            $variant = $variants->get($entry['sku']);
            if ($product === null && $variant === null) {
                continue;
            }

            if ($variant === null || $product === null || (int) $variant->product_id !== (int) $product->id
                || $variant->deleted_at !== null || trim((string) $variant->size) !== $entry['size']) {
                throw new RuntimeException('Конфлікт наявного варіанта '.$entry['sku'].' для товару '.$sku.'.');
            }
        }
    }

    private function insertProduct(string $sku, array $item, int $categoryId): object
    {
        $timestamp = now();
        $chartCode = 'dommood-pizhama-'.$sku;
        $chartId = DB::table('size_charts')->where('code', $chartCode)->where('is_active', true)
            ->whereNull('deleted_at')->value('id');

        if ($chartId === null) {
            if (DB::table('size_charts')->where('code', $chartCode)->exists()) {
                throw new RuntimeException('Розмірна сітка '.$chartCode.' існує, але недоступна.');
            }

            $chartId = DB::table('size_charts')->insertGetId([
                'title' => 'Заміри виробу · '.$item['name'],
                'code' => $chartCode,
                'description' => 'Заміри готової сорочки та штанів у сантиметрах.',
                'content_json' => json_encode($item['size_chart'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'is_active' => true,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $groupId = $item['color_sort_order'] === null ? null : $this->ginghamGroupId();
        $id = DB::table('products')->insertGetId([
            'sku' => $sku,
            'primary_category_id' => $categoryId,
            'size_chart_id' => $chartId,
            'color_group_id' => $groupId,
            'color_sort_order' => $item['color_sort_order'] ?? 0,
            'name' => $item['name'],
            'slug' => $item['slug'],
            'short_description' => $item['short_description'],
            'description' => $item['description'],
            'meta_title' => $item['name'].' | DomMood',
            'meta_description' => $item['meta_description'],
            'price_cents' => $item['price_cents'],
            'old_price_cents' => $item['old_price_cents'],
            'stock_status' => array_sum(array_column($item['variants'], 'stock_quantity')) > 0 ? 'in_stock' : 'out_of_stock',
            'status' => 'active',
            'currency' => 'UAH',
            'published_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        DB::table('category_product')->insert([
            'category_id' => $categoryId,
            'product_id' => $id,
            'is_primary' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        DB::table('product_variants')->insert(array_map(fn (array $variant, int $index): array => [
            'product_id' => $id,
            'sku' => $variant['sku'],
            'name' => $item['color_name'].' · '.$variant['size'],
            'color_name' => $item['color_name'],
            'color_hex' => $item['color_hex'],
            'size' => $variant['size'],
            'price_cents' => $variant['price_cents'],
            'old_price_cents' => $variant['old_price_cents'],
            'stock_quantity' => $variant['stock_quantity'],
            'reserved_quantity' => 0,
            'is_active' => true,
            'sort_order' => $index,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $item['variants'], array_keys($item['variants'])));

        return (object) ['id' => $id, 'slug' => $item['slug'], 'name' => $item['name']];
    }

    private function ginghamGroupId(): ?int
    {
        $code = 'pizhamy-flanel-dribna-klitynka';
        $group = DB::table('product_color_groups')->where('code', $code)->first();
        if ($group) {
            return $group->deleted_at === null && $group->is_active ? (int) $group->id : null;
        }

        return DB::table('product_color_groups')->insertGetId([
            'code' => $code,
            'name' => 'Фланелеві піжами в дрібну клітинку',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addPhotos(string $sku, object $product, array $photos): void
    {
        $disk = Storage::disk('public');
        $images = DB::table('product_images')->where('product_id', $product->id)->whereNull('product_variant_id');
        $existing = (clone $images)->orderBy('sort_order')->get()->keyBy('path');
        $prefix = self::MEDIA_PREFIX.'/'.$sku.'/';
        $primary = $prefix.'photo-01.webp';
        $oldPrefix = 'products/pajamas/'.$sku.'/';
        $mainImages = $existing->where('is_main', true);
        $promote = $mainImages->every(fn (object $photo): bool => $photo->disk === 'public'
            && (str_starts_with($photo->path, $oldPrefix) || $photo->path === $primary));
        $sortOrder = $promote ? 0 : (int) $existing->max('sort_order') + 1;
        $timestamp = now();

        foreach ($photos as $index => $source) {
            $path = $prefix.basename($source);
            if (! $disk->exists($path)) {
                $stream = fopen($source, 'rb');
                if ($stream === false) {
                    throw new RuntimeException('Не вдалося відкрити фото '.$path.'.');
                }
                try {
                    if (! $disk->put($path, $stream)) {
                        throw new RuntimeException('Не вдалося зберегти фото '.$path.'.');
                    }
                } finally {
                    fclose($stream);
                }
            }

            if (! $existing->has($path)) {
                (clone $images)->insert([
                    'product_id' => $product->id,
                    'disk' => 'public',
                    'path' => $path,
                    'alt' => $product->name,
                    'is_main' => $index === 0 && $promote,
                    'sort_order' => $sortOrder + $index,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
            }
        }

        if ($promote && ! (bool) $existing->get($primary)?->is_main) {
            (clone $images)->where('disk', 'public')->where('path', 'like', $oldPrefix.'%')
                ->update([
                    'is_main' => false,
                    'sort_order' => DB::raw('sort_order + '.count($photos)),
                    'updated_at' => $timestamp,
                ]);
            (clone $images)->where('disk', 'public')->where('path', $primary)
                ->where('is_main', false)->update(['is_main' => true, 'updated_at' => $timestamp]);
            // Оновлюємо спільні мініатюри лише після збереження нової галереї в БД.
            DB::afterCommit(fn () => app(ProductImageOptimizer::class)
                ->storeResponsiveVersions($primary, 'products/'.$product->id, $product->slug));
        }
    }
};
