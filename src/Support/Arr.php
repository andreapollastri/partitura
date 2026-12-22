<?php

declare(strict_types=1);

namespace Partitura\Support;

final class Arr
{
    /**
     * @param array<array-key, mixed> $array
     */
    public static function get(array $array, ?string $key, mixed $default = null): mixed
    {
        if ($key === null || $key === '') {
            return $array;
        }

        if (array_key_exists($key, $array)) {
            return $array[$key];
        }

        foreach (explode('.', $key) as $part) {
            if (!is_array($array) || !array_key_exists($part, $array)) {
                return $default;
            }

            $array = $array[$part];
        }

        return $array;
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function set(array &$array, string $key, mixed $value): void
    {
        $parts = explode('.', $key);
        $last = array_pop($parts);

        foreach ($parts as $part) {
            if (!is_array($array[$part] ?? null)) {
                $array[$part] = [];
            }

            $array = &$array[$part];
        }

        $array[$last] = $value;
    }
}
