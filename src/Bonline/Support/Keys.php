<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Support;

/**
 * Reads a Business Online answer whichever case its keys are in.
 *
 * The bank's pages name the fields in PascalCase (Id, Records, SenderDetails), and so does the live API on the
 * routes this SDK calls; the JSON samples of its api/v2 pages are camelCase (id, records, senderDetails).
 *
 * @internal
 */
final class Keys
{
    /**
     * The value under a PascalCase key or, when that is absent or null, under its camelCase twin.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function pick(array $data, string $key, mixed $default = null): mixed
    {
        return $data[$key] ?? $data[lcfirst($key)] ?? $default;
    }

    /**
     * The same array with every key's first letter in upper case, in the same order. An array already in PascalCase
     * comes back as it is; where both forms of a key are present the value is the one pick() gives: the PascalCase
     * one unless it is null.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function pascal(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $pascal = is_string($key) ? ucfirst($key) : $key;
            if ($pascal !== $key && isset($data[$pascal])) {
                continue;
            }
            $out[$pascal] = is_string($key) ? self::pick($data, $pascal) : $value;
        }

        return $out;
    }
}
