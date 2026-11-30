<?php

namespace SQLiteHub\Laravel\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use SQLiteHub\Laravel\Vector;

/**
 * Eloquent cast for a vector column: set an array (or collection) of numbers, get a list of floats back. Stored as
 * a float32 blob; values stored as JSON text ('[0.1,0.2]') read back too.
 *
 * @implements CastsAttributes<list<float>|null, iterable<mixed>|Vector|null>
 */
class AsVector implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return match (true) {
            $value === null => null,
            $value instanceof Vector => $value->values,
            self::isJson((string) $value) => (new Vector(json_decode((string) $value, true)))->values,
            default => Vector::fromBinary((string) $value)->values,
        };
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?Vector
    {
        return $value === null || $value instanceof Vector ? $value : new Vector($value);
    }

    private static function isJson(string $value): bool
    {
        return str_starts_with($value, '[') && str_ends_with($value, ']') && is_array(json_decode($value, true));
    }
}
