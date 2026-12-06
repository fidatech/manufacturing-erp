<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Paper numbers: SI-000001, PI-000001 ... Call inside a database transaction. */
class Sequence
{
    /**
     * A plain counting number (1, 2, 3 ...) kept under its own key: the next one after the last,
     * or after $after the first time (for numbers people typed before the counter existed).
     */
    public static function count(string $key, int $after = 0): string
    {
        $key = 'count.'.$key;
        $row = DB::table('settings')->where('key', $key)->lockForUpdate()->first();
        $next = max($row ? (int) $row->value : 0, $after) + 1;
        if ($row) {
            DB::table('settings')->where('key', $key)->update(['value' => (string) $next]);
        } else {
            DB::table('settings')->insert(['key' => $key, 'value' => (string) $next]);
        }

        return (string) $next;
    }

    /** The number count() would give next, to show on a form (nothing is taken). */
    public static function peek(string $key, int $after = 0): string
    {
        return (string) (max((int) DB::table('settings')->where('key', 'count.'.$key)->value('value'), $after) + 1);
    }

    public static function next(string $prefix): string
    {
        $key = 'seq.'.$prefix;
        $row = DB::table('settings')->where('key', $key)->lockForUpdate()->first();
        $next = $row ? ((int) $row->value) + 1 : 1;

        if ($row) {
            DB::table('settings')->where('key', $key)->update(['value' => (string) $next]);
        } else {
            DB::table('settings')->insert(['key' => $key, 'value' => (string) $next]);
        }

        return sprintf('%s-%06d', $prefix, $next);
    }
}
