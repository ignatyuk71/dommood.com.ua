<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // DomMood 2012: title, description and original photo identify red fur.
        // Correct only the known stale black characteristic, never the shared value.
        $product = DB::table('products')->where('sku', '2012')->whereNull('deleted_at')->first();
        if ($product && str_contains(mb_strtolower($product->name), 'червон')) {
            $color = DB::table('attributes')->where('name', 'Колір')->first();
            if ($color) {
                $black = DB::table('attribute_values')->where('attribute_id', $color->id)->where('value', 'Чорний')->first();
                $red = DB::table('attribute_values')->where('attribute_id', $color->id)->where('value', 'Червоний')->first();
                if ($black && $red) {
                    $current = DB::table('product_attribute_values')->where('product_id', $product->id)->where('attribute_id', $color->id);
                    if ($current->count() === 1 && (clone $current)->where('attribute_value_id', $black->id)->exists()) {
                        $current->where('attribute_value_id', $black->id)->update(['attribute_value_id' => $red->id, 'updated_at' => now()]);
                    }
                }
            }
        }

        // Each outdoor color is a separate product, and the published product
        // characteristic and title agree. These existing size variants were
        // accidentally all labeled black. Update only the known legacy value.
        $verified = [
            '3011' => 'Сірий', '3012' => 'Червоний', '3013' => 'Білий',
            '3014' => 'Блакитний', '3015' => 'Коричневий', '3016' => 'Малиновий',
            '3017' => 'Молочний', '3018' => 'Бежевий', '3019' => 'Рожевий',
            '3020' => 'Рожевий', '3021' => 'Синій', '3022' => 'Зелений', '3023' => 'Бузковий',
        ];
        foreach ($verified as $sku => $expectedColor) {
            $product = DB::table('products')->where('sku', $sku)->whereNull('deleted_at')->first();
            if (! $product) {
                continue;
            }
            $values = DB::table('product_attribute_values as p')
                ->join('attributes as a', 'a.id', '=', 'p.attribute_id')
                ->join('attribute_values as av', 'av.id', '=', 'p.attribute_value_id')
                ->where('p.product_id', $product->id)->where('a.name', 'Колір')
                ->get(['av.value', 'av.color_hex']);
            $color = $values->count() === 1 ? $values->first() : null;
            if (! $color || $color->value !== $expectedColor) {
                continue;
            }
            DB::table('product_variants')->where('product_id', $product->id)
                ->whereNull('deleted_at')->where('color_name', 'Чорний')
                ->update(['color_name' => $expectedColor, 'color_hex' => $color->color_hex, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Do not restore data known to be inaccurate or undo later catalog edits.
    }
};
