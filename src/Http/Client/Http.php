<?php

declare(strict_types=1);

namespace Partitura\Http\Client;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Where a request to a service — a tracker, an error tracker, a scanner —
 * begins. It goes through Symfony's HttpClient.
 */
final class Http
{
    private static ?HttpClientInterface $client = null;

    /**
     * The client to use from now on: the one of the application, or the
     * mock of a test. Null goes back to one of our own.
     */
    public static function use(?HttpClientInterface $client): void
    {
        self::$client = $client;
    }

    public static function client(): HttpClientInterface
    {
        return self::$client ??= HttpClient::create();
    }

    public static function new(): PendingRequest
    {
        return new PendingRequest();
    }

    public static function timeout(int|float $seconds): PendingRequest
    {
        return self::new()->timeout($seconds);
    }

    public static function acceptJson(): PendingRequest
    {
        return self::new()->acceptJson();
    }

    /**
     * Several requests at the same time. One that finds no answer is a
     * ConnectionException in its place.
     *
     * @param callable(Pool): array<array-key, mixed> $build
     *
     * @return array<string, Response|ConnectionException>
     */
    public static function pool(callable $build): array
    {
        $pool = new Pool();
        $build($pool);

        return $pool->answers();
    }
}
