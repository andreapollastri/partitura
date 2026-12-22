<?php

declare(strict_types=1);

namespace Partitura\Support;

/**
 * What an integration answered a moment ago, kept in `cache.app`.
 */
final class Cache
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $item = App::cache()->getItem(self::key($key));

        return $item->isHit() ? $item->get() : $default;
    }

    public static function put(string $key, mixed $value, \DateTimeInterface|int|null $until = null): void
    {
        $item = App::cache()->getItem(self::key($key))->set($value);

        $until instanceof \DateTimeInterface ? $item->expiresAt($until) : $item->expiresAfter($until);

        App::cache()->save($item);
    }

    public static function forget(string $key): void
    {
        App::cache()->deleteItem(self::key($key));
    }

    public static function pull(string $key, mixed $default = null): mixed
    {
        $value = self::get($key, $default);
        self::forget($key);

        return $value;
    }

    /**
     * PSR-6 reserves `{}()/\@:` in a key.
     */
    private static function key(string $key): string
    {
        return 'partitura.'.hash('xxh128', $key);
    }
}
