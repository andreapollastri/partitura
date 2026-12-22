<?php

declare(strict_types=1);

namespace Partitura\Support;

/**
 * For a service that remembers what it read — the backlog, the settings, git —
 * so that one request reads it once.
 *
 * Under PHP-FPM that memory ends with the request. In a worker (FrankenPHP,
 * RoadRunner, Swoole) the same objects answer the next one, when an agent may
 * have changed the files from a terminal: Symfony calls `reset()` in between,
 * and every property goes back to what its declaration says.
 *
 * A property that keeps something else than a memory has no default, or is set
 * by the constructor from an argument of its own.
 */
trait ForgetsBetweenRequests
{
    public function reset(): void
    {
        static $forgotten = [];

        // A closure, bound to the class that declares the property: some are private.
        $forgotten[static::class] ??= self::memories(static::class);

        foreach ($forgotten[static::class] as $forget) {
            $forget($this);
        }
    }

    /**
     * @param class-string $class
     *
     * @return list<\Closure(object): void>
     */
    private static function memories(string $class): array
    {
        $memories = [];

        foreach ((new \ReflectionClass($class))->getProperties() as $property) {
            if ($property->isStatic() || $property->isPromoted() || $property->isReadOnly() || !$property->hasDefaultValue() || !$property->hasType()) {
                continue;
            }

            [$name, $default] = [$property->getName(), $property->getDefaultValue()];
            $memories[] = \Closure::bind(static function (object $service) use ($name, $default): void {
                $service->{$name} = $default;
            }, null, $property->getDeclaringClass()->getName());
        }

        return $memories;
    }
}
