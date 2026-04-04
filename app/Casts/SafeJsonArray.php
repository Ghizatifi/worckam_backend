<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * JSON "images" (ou autre tableau) : évite JsonException / crash si la BDD contient une chaîne invalide.
 */
class SafeJsonArray implements CastsAttributes
{
    /**
     * @param  Model  $model
     * @param  array<string, mixed>  $attributes
     * @return array<int|string, mixed>
     */
    public function get($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    /**
     * @param  Model  $model
     * @param  array<int|string, mixed>|null  $value
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function set($model, string $key, $value, array $attributes)
    {
        if ($value === null || (is_array($value) && $value === [])) {
            return [$key => null];
        }
        if (! is_array($value)) {
            return [$key => null];
        }

        return [$key => json_encode(array_values($value))];
    }
}
