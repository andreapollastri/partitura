<?php

declare(strict_types=1);

namespace Partitura\Support;

use Partitura\Http\Request;
use Partitura\Http\Session;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Where the engine meets the application: its folders, its environment, the
 * options of Partitura, and the services of the bundle.
 *
 * The engine of Partitura is the one of Larapilot, its sibling for Laravel,
 * and stays close to it file by file, so that a fix goes from one to the
 * other. This class is what stands between that code and Symfony. The bundle
 * sets it when the kernel boots; services, commands, and controllers get
 * each other from the container, as everywhere else.
 */
final class App
{
    private static ?Runtime $runtime = null;

    public static function boot(?Runtime $runtime): void
    {
        self::$runtime = $runtime;
    }

    public static function booted(): bool
    {
        return self::$runtime !== null;
    }

    public static function runtime(): Runtime
    {
        return self::$runtime ?? throw new \LogicException('Partitura is not booted: enable PartituraBundle in config/bundles.php.');
    }

    /**
     * A service of the bundle, by its class.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public static function get(string $class): object
    {
        return self::runtime()->service($class);
    }

    /**
     * An option of `config/packages/partitura.yaml`, in dot notation.
     */
    public static function option(string $key, mixed $default = null): mixed
    {
        return self::runtime()->options->get($key, $default);
    }

    /**
     * The name of the environment (`APP_ENV`); with names, whether it is
     * one of them.
     *
     * @param string|list<string> ...$names
     *
     * @return ($names is empty ? string : bool)
     */
    public static function environment(string|array ...$names): string|bool
    {
        $environment = self::runtime()->environment;

        if ($names === []) {
            return $environment;
        }

        return in_array($environment, array_merge(...array_map(static fn (string|array $name): array => (array) $name, $names)), true);
    }

    public static function inProduction(): bool
    {
        return in_array(self::runtime()->environment, ['prod', 'production'], true);
    }

    /**
     * `dev` and `test`: whoever reaches the application there is the one who
     * writes it.
     */
    public static function onDeveloperMachine(): bool
    {
        return in_array(self::runtime()->environment, ['dev', 'test'], true);
    }

    public static function debug(): bool
    {
        return self::runtime()->debug;
    }

    public static function secret(): string
    {
        return self::runtime()->secret;
    }

    public static function symfonyVersion(): string
    {
        return Kernel::VERSION;
    }

    /**
     * What the project is called: the `name` of its composer.json, without
     * the vendor.
     */
    public static function name(string $default = ''): string
    {
        $configured = trim((string) self::option('name', ''));

        if ($configured !== '') {
            return $configured;
        }

        $composer = self::path('composer.json');
        $decoded = is_file($composer) ? json_decode((string) file_get_contents($composer), true) : null;
        $name = is_array($decoded) && is_string($decoded['name'] ?? null) ? basename($decoded['name']) : '';

        // What the skeletons of Symfony are called is not a name.
        if ($name === '' || in_array($name, ['skeleton', 'website-skeleton', 'symfony-demo'], true)) {
            $name = basename(self::path());
        }

        return $name !== '' ? $name : $default;
    }

    /**
     * The address the application is served at outside a request, when the
     * router knows it (`router.default_uri`, `DEFAULT_URI`).
     */
    public static function address(): string
    {
        return self::runtime()->defaultUri;
    }

    public static function path(string $path = ''): string
    {
        return self::runtime()->projectDir.($path === '' ? '' : '/'.ltrim($path, '/'));
    }

    public static function varPath(string $path = ''): string
    {
        return self::path('var').($path === '' ? '' : '/'.ltrim($path, '/'));
    }

    public static function logPath(): string
    {
        return self::runtime()->logDir;
    }

    public static function cachePath(string $path = ''): string
    {
        return self::runtime()->cacheDir.($path === '' ? '' : '/'.ltrim($path, '/'));
    }

    /**
     * The file a value for this machine goes in: `.env.local`, which is not
     * committed.
     */
    public static function environmentFile(): string
    {
        return self::path('.env.local');
    }

    public static function console(): ConsoleRunner
    {
        return self::runtime()->console;
    }

    public static function runningInConsole(): bool
    {
        return in_array(\PHP_SAPI, ['cli', 'phpdbg'], true) && !self::hasRequest();
    }

    public static function cache(): CacheItemPoolInterface
    {
        return self::runtime()->cache;
    }

    public static function hasRequest(): bool
    {
        return self::runtime()->requests->getMainRequest() !== null;
    }

    public static function request(): Request
    {
        return Request::of(self::runtime()->requests->getMainRequest() ?? \Symfony\Component\HttpFoundation\Request::create('/'));
    }

    public static function session(): Session
    {
        return new Session(self::runtime()->requests);
    }

    /**
     * Whether a route answers: it is imported, and its part of Partitura is on.
     */
    public static function hasRoute(string $name): bool
    {
        return self::runtime()->hasRoute($name);
    }

    /**
     * The address of a route. A value alone, or a list, fills the variables
     * of its path in order.
     */
    public static function url(string $name, mixed $parameters = [], bool $absolute = true): string
    {
        return self::runtime()->router->generate(
            $name,
            self::runtime()->routeParameters($name, $parameters),
            $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH,
        );
    }

    public static function baseUrl(string $path = ''): string
    {
        $context = self::runtime()->router->getContext();
        $port = match ($context->getScheme()) {
            'https' => $context->getHttpsPort() === 443 ? '' : ':'.$context->getHttpsPort(),
            default => $context->getHttpPort() === 80 ? '' : ':'.$context->getHttpPort(),
        };

        return $context->getScheme().'://'.$context->getHost().$port.preg_replace('#/[^/]+\.php$#', '', $context->getBaseUrl())
            .($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
