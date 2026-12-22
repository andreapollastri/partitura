<?php

declare(strict_types=1);

namespace Partitura\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Hands the Symfony page the configuration the application wrote: which
 * adapter the cache is on, which transports Messenger has. The container
 * forgets it once it is compiled, so what the page reads is kept here, one
 * service for each part: they are made only when the page asks, and a
 * variable that is missing from the environment costs one part and no more.
 */
final class ApplicationConfigPass implements CompilerPassInterface
{
    /** What is kept: the name of the part => the bundle, and the key of its configuration. */
    public const PARTS = [
        'cache' => ['framework', 'cache'],
        'session' => ['framework', 'session'],
        'messenger' => ['framework', 'messenger'],
        'mailer' => ['framework', 'mailer'],
        'notifier' => ['framework', 'notifier'],
        'lock' => ['framework', 'lock'],
        'doctrine' => ['doctrine', 'dbal'],
        'monolog' => ['monolog', 'handlers'],
        'mercure' => ['mercure', 'hubs'],
        'flysystem' => ['flysystem', 'storages'],
        'hashers' => ['security', 'password_hashers'],
        'twig' => ['twig', null],
    ];

    public static function id(string $part): string
    {
        return 'partitura.application.'.$part;
    }

    public function process(ContainerBuilder $container): void
    {
        foreach (self::PARTS as $part => [$extension, $key]) {
            if (!$container->hasDefinition(self::id($part))) {
                continue;
            }

            $values = [];

            foreach ($container->getExtensionConfig($extension) as $config) {
                $values[] = $key === null ? $config : ($config[$key] ?? $config[str_replace('_', '-', $key)] ?? null);
            }

            // Since 8.2 a component is an extension of its own: what is
            // written under `framework.messenger` is moved to `messenger`.
            if ($extension === 'framework') {
                array_push($values, ...$container->getExtensionConfig((string) $key));
            }

            $merged = [];

            foreach ($values as $value) {
                $merged = self::merge($merged, match (true) {
                    is_array($value) => $value,
                    $value === null => [],
                    // `lock: '%env(LOCK_DSN)%'`, `messenger: true`.
                    default => ['value' => $value],
                });
            }

            $container->getDefinition(self::id($part))->setArgument(0, $merged);
        }
    }

    /**
     * What a later file says wins; a list is replaced as a whole.
     *
     * @param array<array-key, mixed> $base
     * @param array<array-key, mixed> $over
     *
     * @return array<array-key, mixed>
     */
    private static function merge(array $base, array $over): array
    {
        foreach ($over as $key => $value) {
            $base[$key] = is_array($value) && is_array($base[$key] ?? null) && !array_is_list($value)
                ? self::merge($base[$key], $value)
                : $value;
        }

        return $base;
    }
}
