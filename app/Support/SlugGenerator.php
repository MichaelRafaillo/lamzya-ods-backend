<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class SlugGenerator
{
    public static function unique(string $base, string $table, string $column = 'slug', ?int $ignoreId = null): string
    {
        $slug = Str::slug($base);
        if ($slug === '') {
            $slug = 'item';
        }

        $original = $slug;
        $counter = 1;

        while (self::exists($table, $column, $slug, $ignoreId)) {
            $slug = $original.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    private static function exists(string $table, string $column, string $slug, ?int $ignoreId): bool
    {
        $query = \Illuminate\Support\Facades\DB::table($table)->where($column, $slug);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }
}
