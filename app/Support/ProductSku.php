<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

final class ProductSku
{
    private const KEY = 'product_sku_sequence';

    public static function preview(): string
    {
        return self::availableAfter((int) DB::table('settings')->where('key', self::KEY)->value('value'));
    }

    public static function next(): string
    {
        return DB::transaction(function () {
            DB::table('settings')->insertOrIgnore([
                'group' => 'internal', 'key' => self::KEY, 'value' => '0', 'type' => 'number',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $sequence = DB::table('settings')->where('key', self::KEY)->lockForUpdate()->first();
            $code = self::availableAfter((int) $sequence->value);
            DB::table('settings')->where('key', self::KEY)->update([
                'value' => (string) (int) substr($code, 4), 'updated_at' => now(),
            ]);

            return $code;
        });
    }

    private static function availableAfter(int $number): string
    {
        do {
            $code = 'PRD-'.str_pad((string) ++$number, 6, '0', STR_PAD_LEFT);
        } while (Product::withoutGlobalScopes()->where('code', $code)->exists());

        return $code;
    }
}
