<?php

declare(strict_types=1);

namespace Partitura\Support;

/**
 * How many times something was tried within a time: a sign-in, a code, a
 * request to the API. The count and the moment it starts over are kept in
 * `cache.app`.
 */
final class RateLimiter
{
    public static function tooManyAttempts(string $key, int $max): bool
    {
        return self::attempts($key) >= $max;
    }

    public static function hit(string $key, int $seconds = 60): int
    {
        $state = self::state($key) ?? ['count' => 0, 'until' => time() + $seconds];
        ++$state['count'];

        Cache::put('limit:'.$key, $state, max(1, $state['until'] - time()));

        return $state['count'];
    }

    public static function attempts(string $key): int
    {
        return self::state($key)['count'] ?? 0;
    }

    public static function availableIn(string $key): int
    {
        return max(0, (self::state($key)['until'] ?? 0) - time());
    }

    public static function clear(string $key): void
    {
        Cache::forget('limit:'.$key);
    }

    /**
     * @return array{count: int, until: int}|null
     */
    private static function state(string $key): ?array
    {
        $state = Cache::get('limit:'.$key);

        return is_array($state) && isset($state['count'], $state['until']) && $state['until'] > time() ? $state : null;
    }
}
