<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Support;

/**
 * Reads values out of a Payments answer without trusting their type.
 *
 * @internal
 */
final class Read
{
    /**
     * A string or a number as a string; null for anything else and for an empty string.
     */
    public static function text(mixed $value): ?string
    {
        return (is_string($value) || is_int($value) || is_float($value)) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * An amount the bank sends as a string ("100.5") as a float; null when it is not a number.
     */
    public static function amount(mixed $value): ?float
    {
        return (is_string($value) || is_int($value) || is_float($value)) && is_numeric($value) ? (float) $value : null;
    }

    /**
     * The JSON object under a key; an empty array when it is absent or not an object.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    public static function object(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * The JSON objects of a list under a key, anything else in it left out.
     *
     * @param  array<array-key, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function objects(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
