<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

use Partitura\Support\App;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;

/**
 * The console of the scratch application.
 */
final class Console
{
    private static string $output = '';

    /**
     * @param array<string, mixed> $parameters
     */
    public static function call(string $command, array $parameters = []): int
    {
        test()->container();
        [$code, self::$output] = App::console()->run($command, array_filter($parameters, static fn (mixed $value): bool => $value !== false && $value !== null));

        return $code;
    }

    /**
     * Every command the console offers, by name.
     *
     * @return array<string, Command>
     */
    public static function all(): array
    {
        $application = new Application(test()->kernel());

        return $application->all();
    }

    /**
     * What the last command printed.
     */
    public static function output(): string
    {
        return self::$output;
    }

    /**
     * What the last command answered, as data.
     *
     * @return array<string, mixed>
     */
    public static function envelope(): array
    {
        $decoded = json_decode(trim(self::$output), true);

        return is_array($decoded) ? $decoded : [];
    }
}
