<?php

declare(strict_types=1);

namespace Partitura\Support;

/**
 * A variable of the environment, as `.env` and the server give it: `true`,
 * `false`, and `null` are what they say, and an unset one is the default.
 */
final class Env
{
    public static function get(string $name, mixed $default = null): mixed
    {
        $value = $_ENV[$name] ?? (str_starts_with($name, 'HTTP_') ? null : ($_SERVER[$name] ?? null)) ?? getenv($name);

        if ($value === false || !is_scalar($value)) {
            return $default;
        }

        $value = (string) $value;

        return match (strtolower($value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $value,
        };
    }
}
