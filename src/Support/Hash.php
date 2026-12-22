<?php

declare(strict_types=1);

namespace Partitura\Support;

final class Hash
{
    public static function make(#[\SensitiveParameter] string $value): string
    {
        return password_hash($value, \PASSWORD_DEFAULT);
    }

    public static function check(#[\SensitiveParameter] string $value, string $hash): bool
    {
        return $hash !== '' && password_verify($value, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, \PASSWORD_DEFAULT);
    }
}
