<?php

declare(strict_types=1);

namespace Partitura\Support;

use Partitura\EventListener\DoorListener;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;

/**
 * What `App` hands out, put together by the container.
 */
final class Runtime
{
    /** @var array<string, list<string>> */
    private array $variables = [];

    public function __construct(
        private readonly ContainerInterface $services,
        public readonly Options $options,
        public readonly RouterInterface $router,
        public readonly RequestStack $requests,
        public readonly CacheItemPoolInterface $cache,
        public readonly ConsoleRunner $console,
        public readonly string $projectDir,
        public readonly string $environment,
        public readonly bool $debug,
        public readonly string $cacheDir,
        public readonly string $logDir,
        public readonly string $secret = '',
        public readonly string $defaultUri = '',
        public readonly string $locale = 'en',
        public readonly ?ContainerInterface $application = null,
        public readonly ?ContainerInterface $schedules = null,
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function service(string $class): object
    {
        $service = $this->services->get($class);

        return $service instanceof $class ? $service : throw new \LogicException($class.' is not a service of Partitura.');
    }

    /**
     * A service of the application it may not have: Doctrine, the mailer.
     */
    public function optional(string $name): ?object
    {
        $service = $this->application?->has($name) ? $this->application->get($name) : null;

        return is_object($service) ? $service : null;
    }

    /**
     * What the application wrote for one part of its configuration — one
     * of `ApplicationConfigPass::PARTS`.
     *
     * @return array<array-key, mixed>
     */
    public function configured(string $part): array
    {
        $configured = $this->optional('config.'.$part);

        return $configured instanceof \ArrayObject ? $configured->getArrayCopy() : [];
    }

    public function hasRoute(string $name): bool
    {
        $route = $this->router->getRouteCollection()->get($name);

        return $route !== null && DoorListener::answers($route->getDefaults());
    }

    /**
     * @return array<string, mixed>
     */
    public function routeParameters(string $name, mixed $parameters): array
    {
        if (!is_array($parameters)) {
            $parameters = [$parameters];
        }

        $named = [];
        $position = 0;

        foreach ($parameters as $key => $value) {
            if (is_int($key)) {
                $key = $this->variablesOf($name)[$position++] ?? (string) $key;
            }

            if ($value !== null) {
                $named[$key] = $value instanceof \Stringable ? (string) $value : $value;
            }
        }

        return $named;
    }

    /**
     * @return list<string>
     */
    private function variablesOf(string $name): array
    {
        return $this->variables[$name] ??= $this->router->getRouteCollection()->get($name)?->compile()->getPathVariables() ?? [];
    }
}
