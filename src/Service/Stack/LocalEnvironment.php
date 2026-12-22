<?php

declare(strict_types=1);

namespace Partitura\Service\Stack;

use Symfony\Component\Process\ExecutableFinder;

/**
 * What serves the application on the machine of a developer: the Symfony
 * CLI, Yerd, Lerd, DDEV, Lando, Symfony Docker, Herd, Valet.
 *
 * Two questions, kept apart. *Which one runs this very process* is read from
 * what the process was given — the PHP it runs on, the variables a container
 * sets — and is a fact. *Which ones the project is set up for* is read from
 * the files the team commits, and may name one this machine has not got.
 */
class LocalEnvironment
{
    public const NAMES = [
        'symfony' => 'Symfony CLI',
        'yerd' => 'Yerd',
        'lerd' => 'Lerd',
        'ddev' => 'DDEV',
        'lando' => 'Lando',
        'docker' => 'Symfony Docker',
        'herd' => 'Herd',
        'valet' => 'Valet',
    ];

    /**
     * The file each one keeps in a project.
     */
    public const FILES = [
        'symfony' => '.symfony.local.yaml',
        'yerd' => '.yerd.toml',
        'lerd' => '.lerd.yaml',
        'ddev' => '.ddev/config.yaml',
        'lando' => '.lando.yml',
        'docker' => 'frankenphp/Caddyfile',
        'herd' => 'herd.yml',
        'valet' => '.valetrc',
    ];

    /**
     * Those with the project mounted at another path than on the host: what
     * a command says of a file is of no use to an agent out there.
     */
    private const CONTAINERS = ['ddev', 'lando', 'docker'];

    /**
     * The environment this process runs in, or null when nothing says.
     */
    public function running(): ?string
    {
        return match (true) {
            $this->variable('IS_DDEV_PROJECT') === 'true' => 'ddev',
            strtoupper((string) $this->variable('LANDO')) === 'ON' => 'lando',
            $this->variable('LERD_SITE') !== null => 'lerd',
            // The image of Symfony Docker is the one of FrankenPHP.
            $this->variable('FRANKENPHP_VERSION') !== null && $this->inContainer() => 'docker',
            // Set for every process the CLI starts, empty when it found no
            // service in Docker to connect it to.
            getenv('SYMFONY_DOCKER_ENV') !== false => 'symfony',
            default => $this->byPhp($this->php()),
        };
    }

    /**
     * Whose PHP a binary is: the native ones keep their own under a folder
     * of theirs.
     */
    public function byPhp(string $binary): ?string
    {
        $path = str_replace('\\', '/', $binary);

        return match (true) {
            str_contains($path, '/io.yerd.Yerd/'), str_contains($path, '/share/yerd/') => 'yerd',
            str_contains($path, '/share/lerd/') => 'lerd',
            str_contains($path, '/Application Support/Herd/'), str_contains($path, '/.config/herd/') => 'herd',
            default => null,
        };
    }

    /**
     * The environments the files of the project are for.
     *
     * @return list<string>
     */
    public function configured(string $root): array
    {
        $found = [];

        foreach (self::FILES as $key => $file) {
            if (is_file($root.'/'.$file)) {
                $found[] = $key;
            }
        }

        return $found;
    }

    public function container(?string $key): bool
    {
        return in_array($key, self::CONTAINERS, true);
    }

    /**
     * How the console of the application is run so that it runs where the
     * application does.
     *
     * Inside a container the answer is for the agent on the host. With Yerd
     * a bare `php` is the default version of the machine and not the one of
     * the site, so a project that commits a `.yerd.toml` goes through
     * `yerd exec`. The `php` of Lerd, Herd, and Valet already follows the
     * project. A project whose database runs in Docker Compose goes through
     * the Symfony CLI, which knows the port it was given.
     */
    public function consoleCommand(string $root): string
    {
        return match ($this->running()) {
            'ddev' => 'ddev exec php bin/console',
            'lando' => 'lando php bin/console',
            'docker' => 'docker compose exec php bin/console',
            'yerd' => is_file($root.'/'.self::FILES['yerd']) && $this->has('yerd') ? 'yerd exec php bin/console' : 'php bin/console',
            default => $this->composeFile($root) !== null && $this->has('symfony') ? 'symfony console' : 'php bin/console',
        };
    }

    /**
     * The Compose file of the project, by the names Docker looks for.
     */
    public function composeFile(string $root): ?string
    {
        foreach (['compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'] as $file) {
            if (is_file($root.'/'.$file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Where the native ones put their commands — for a web server or a
     * daemon, whose PATH is shorter than the one of a terminal.
     *
     * @return list<string>
     */
    public static function binaries(string $home): array
    {
        return [
            $home.'/Library/Application Support/Herd/bin',
            $home.'/Library/Application Support/io.yerd.Yerd/bin',
            $home.'/.local/share/yerd/bin',
            $home.'/.local/share/lerd/bin',
        ];
    }

    /**
     * @return array{running: string|null, name: string|null, configured: list<string>, container: bool}
     */
    public function describe(string $root): array
    {
        $running = $this->running();

        return [
            'running' => $running,
            'name' => $running === null ? null : self::NAMES[$running],
            'configured' => array_map(static fn (string $key): string => self::NAMES[$key], $this->configured($root)),
            'container' => $this->container($running),
        ];
    }

    protected function inContainer(): bool
    {
        return is_file('/.dockerenv') || is_file('/run/.containerenv');
    }

    protected function php(): string
    {
        return PHP_BINARY;
    }

    protected function has(string $command): bool
    {
        return (new ExecutableFinder())->find($command) !== null;
    }

    protected function variable(string $name): ?string
    {
        $value = getenv($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
