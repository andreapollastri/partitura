<?php

declare(strict_types=1);

namespace Partitura\Service\Stack;

use Partitura\Support\ForgetsBetweenRequests;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The configuration of the bundles as the project wrote it: the files of
 * `config/packages/`, those of one environment on top, `when@prod` blocks
 * included.
 *
 * `debug:config` knows more — the defaults, what a bundle adds — and takes
 * seconds: too long for a page. What is asked here are the values a team
 * writes down, and in which file. The container is not touched, and the
 * value of an environment variable is never returned, only its name.
 */
class PackageConfig implements ResetInterface
{
    use ForgetsBetweenRequests;

    /**
     * Roots Symfony 8.2 takes out of `framework`: `messenger:` is what
     * `framework.messenger` was. Both are read.
     */
    private const FRAMEWORK = 'framework';

    /** @var array<string, list<array{file: string, environment: string|null, values: array<string, mixed>}>> */
    private array $documents = [];

    /**
     * What each file says, in the order the kernel loads them.
     *
     * @return list<array{file: string, environment: string|null, values: array<string, mixed>}>
     */
    public function documents(string $root, string $environment): array
    {
        $root = rtrim($root, '/');
        $files = [];

        foreach (['config/packages' => null, 'config/packages/'.$environment => $environment] as $folder => $only) {
            $found = glob($root.'/'.$folder.'/*.{yaml,yml,php}', GLOB_BRACE) ?: [];
            sort($found);

            foreach ($found as $path) {
                $files[] = [$path, $only];
            }
        }

        foreach (['services.yaml', 'services_'.$environment.'.yaml'] as $name) {
            $files[] = [$root.'/config/'.$name, $name === 'services.yaml' ? null : $environment];
        }

        $key = $environment.'|'.implode('|', array_map(static fn (array $file): string => $file[0].'@'.(is_file($file[0]) ? filemtime($file[0]).'.'.filesize($file[0]) : ''), $files));

        if (isset($this->documents[$key])) {
            return $this->documents[$key];
        }

        $general = [];
        $own = [];

        foreach ($files as [$path, $only]) {
            $values = is_file($path) && filesize($path) <= 512 * 1024 ? $this->read($path) : [];
            $file = ltrim(substr($path, strlen($root)), '/');
            $when = $values['when@'.$environment] ?? null;
            $values = array_filter($values, static fn (string|int $name): bool => !str_starts_with((string) $name, 'when@'), ARRAY_FILTER_USE_KEY);

            if ($values !== []) {
                $only === null
                    ? $general[] = ['file' => $file, 'environment' => null, 'values' => $values]
                    : $own[] = ['file' => $file, 'environment' => $only, 'values' => $values];
            }

            if (is_array($when) && $when !== []) {
                $own[] = ['file' => $file, 'environment' => $environment, 'values' => $when];
            }
        }

        // One project per process, or close: no need to keep the older ones.
        $this->documents = [$key => array_merge($general, $own)];

        return $this->documents[$key];
    }

    /**
     * The value at a path like `framework.mailer.dsn`, the last file that
     * sets it winning; lists and maps are merged as Symfony does with maps.
     */
    public function get(string $root, string $environment, string $path, mixed $default = null): mixed
    {
        $value = $default;

        foreach ($this->where($root, $environment, $path) as $found) {
            $value = is_array($value) && is_array($found['value'])
                ? array_replace_recursive($value, $found['value'])
                : $found['value'];
        }

        return $value;
    }

    /**
     * Every file that sets a path, with what it sets.
     *
     * @return list<array{file: string, environment: string|null, value: mixed}>
     */
    public function where(string $root, string $environment, string $path): array
    {
        $paths = [explode('.', $path)];

        if ($paths[0][0] === self::FRAMEWORK && count($paths[0]) > 1) {
            $paths[] = array_slice($paths[0], 1);
        }

        $found = [];

        foreach ($this->documents($root, $environment) as $document) {
            foreach ($paths as $segments) {
                $value = $document['values'];

                foreach ($segments as $segment) {
                    if (!is_array($value) || !array_key_exists($segment, $value)) {
                        continue 2;
                    }

                    $value = $value[$segment];
                }

                $found[] = ['file' => $document['file'], 'environment' => $document['environment'], 'value' => $value];
            }
        }

        return $found;
    }

    /**
     * The first keys the project configures: `doctrine`, `monolog`, ….
     *
     * @return list<string>
     */
    public function roots(string $root, string $environment): array
    {
        $roots = [];

        foreach ($this->documents($root, $environment) as $document) {
            foreach (array_keys($document['values']) as $name) {
                $roots[(string) $name] = true;
            }
        }

        return array_keys($roots);
    }

    /**
     * What a DSN connects to — `redis`, `doctrine`, `amqp`, `flock` — and
     * nothing else of it: the rest may be a password. An environment
     * variable that is not readable here (a secret of the vault, one set on
     * the server only) is told by its name.
     */
    public function scheme(mixed $dsn): ?string
    {
        if (!is_string($dsn) || trim($dsn) === '') {
            return null;
        }

        $dsn = trim($dsn);

        if (preg_match('/^%env\(((?:[^()]*:)?(\w+))\)%$/', $dsn, $match) === 1) {
            $value = $this->variable($match[2]);

            return $value === null ? 'env('.$match[2].')' : $this->scheme($value);
        }

        // `flock`, `semaphore`, `sync`: a word alone is a DSN for some.
        return preg_match('/^([a-z][a-z0-9+.-]*)(?:$|:|\()/i', $dsn, $match) === 1 ? strtolower($match[1]) : null;
    }

    public function variable(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function read(string $path): array
    {
        try {
            $values = str_ends_with($path, '.php') ? $this->php($path) : Yaml::parseFile($path, Yaml::PARSE_CUSTOM_TAGS);
        } catch (\Throwable) {
            // A file Symfony itself would refuse: nothing to read from it.
            return [];
        }

        return is_array($values) ? $this->plain($values) : [];
    }

    /**
     * A file in PHP counts when it returns its values (`App::config([…])`);
     * the older ones return a function only the container can call.
     */
    protected function php(string $path): mixed
    {
        $code = (string) file_get_contents($path);

        if (preg_match('/^\s*return\s+(?:\[|(?:\\\\?[\w\\\\]*\\\\)?App::config\()/m', $code) !== 1 || preg_match('/^\s*(?:final\s+|abstract\s+)?(?:function|class|const|define)\b/m', $code) === 1) {
            return null;
        }

        ob_start();

        try {
            return (static fn (string $file): mixed => require $file)($path);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<string, mixed>
     */
    protected function plain(array $values): array
    {
        $plain = [];

        foreach ($values as $key => $value) {
            $value = $value instanceof TaggedValue ? $value->getValue() : $value;
            $plain[$key] = is_array($value) ? $this->plain($value) : $value;
        }

        return $plain;
    }
}
