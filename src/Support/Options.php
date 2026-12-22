<?php

declare(strict_types=1);

namespace Partitura\Support;

/**
 * The options of Partitura: the defaults of `config/options.php` — which
 * read the `PARTITURA_*` variables of the environment — under what
 * `config/packages/partitura.yaml` sets.
 */
final class Options
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /** @var array<string, mixed> */
    private array $overrides = [];

    /**
     * @param array<string, mixed> $project
     */
    public function __construct(private readonly string $projectDir, private readonly array $project = [])
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(string $projectDir): array
    {
        return require dirname(__DIR__, 2).'/config/options.php';
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->all(), $key, $default);
    }

    /**
     * For the length of the process: what a test, or a command, turns on.
     */
    public function set(string $key, mixed $value): void
    {
        Arr::set($this->overrides, $key, $value);
        $values = $this->all();
        Arr::set($values, $key, $value);
        $this->values = $values;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values ??= self::merge(self::merge(self::defaults($this->projectDir), $this->project), $this->overrides);
    }

    /**
     * Maps are merged key by key; a list, or a value, takes the place of
     * the one before.
     *
     * @param array<string, mixed> $under
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private static function merge(array $under, array $over): array
    {
        foreach ($over as $key => $value) {
            $under[$key] = is_array($value) && !array_is_list($value) && is_array($under[$key] ?? null) && !array_is_list($under[$key])
                ? self::merge($under[$key], $value)
                : $value;
        }

        return $under;
    }
}
