<?php

namespace Tests\Feature;

use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductAttribute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifiedCatalogColorsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_verified_stale_colors_are_corrected_without_changing_stock_or_price(): void
    {
        $attribute = ProductAttribute::query()->create(['name' => 'Колір', 'slug' => 'kolir-test', 'type' => ProductAttribute::TYPE_COLOR]);
        $black = AttributeValue::query()->create(['attribute_id' => $attribute->id, 'value' => 'Чорний', 'slug' => 'black']);
        $red = AttributeValue::query()->create(['attribute_id' => $attribute->id, 'value' => 'Червоний', 'slug' => 'red', 'color_hex' => '#ff0000']);
        $halluci = Product::query()->create(['name' => 'Капці Halluci червоного кольору', 'sku' => '2012', 'slug' => 'test-halluci']);
        $outdoor = Product::query()->create(['name' => 'Червоні капці для вулиці', 'sku' => '3012', 'slug' => 'test-outdoor']);
        $other = Product::query()->create(['name' => 'Чорні капці', 'sku' => '3010', 'slug' => 'test-black']);
        $halluci->attributeValues()->attach($black->id, ['attribute_id' => $attribute->id]);
        $outdoor->attributeValues()->attach($red->id, ['attribute_id' => $attribute->id]);
        $other->attributeValues()->attach($black->id, ['attribute_id' => $attribute->id]);
        $variant = $outdoor->variants()->create(['sku' => '3012-36-37', 'color_name' => 'Чорний', 'stock_quantity' => 3, 'price_cents' => 58000, 'size' => '36/37']);
        $otherVariant = $other->variants()->create(['sku' => '3010-36-37', 'color_name' => 'Чорний', 'stock_quantity' => 5]);
        $migration = require database_path('migrations/2026_12_27_010000_correct_verified_catalog_colors.php');
        $migration->up();

        $this->assertSame(['Червоний'], $halluci->fresh()->attributeValues()->pluck('value')->all());
        $this->assertSame('Червоний', $variant->fresh()->color_name);
        $this->assertSame(58000, $variant->fresh()->price_cents);
        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertSame('Чорний', $otherVariant->fresh()->color_name);
        $this->assertSame(['Чорний'], $other->fresh()->attributeValues()->pluck('value')->all());
    }
}
