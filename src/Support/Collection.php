<?php

declare(strict_types=1);

namespace Partitura\Support;

/**
 * The few steps the engine and its pages chain on a list.
 *
 * @implements \IteratorAggregate<array-key, mixed>
 */
final class Collection implements \Countable, \IteratorAggregate
{
    /** @var array<array-key, mixed> */
    private array $items;

    /**
     * @param iterable<array-key, mixed>|null $items
     */
    public function __construct(?iterable $items = [])
    {
        $this->items = $items === null ? [] : (is_array($items) ? $items : iterator_to_array($items));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->items;
    }

    public function map(callable $callback): self
    {
        $keys = array_keys($this->items);

        return new self(array_combine($keys, array_map($callback, $this->items, $keys)));
    }

    public function mapWithKeys(callable $callback): self
    {
        $mapped = [];

        foreach ($this->items as $key => $item) {
            $mapped = $callback($item, $key) + $mapped;
        }

        return new self($mapped);
    }

    public function filter(?callable $callback = null): self
    {
        return new self($callback === null ? array_filter($this->items) : array_filter($this->items, $callback, \ARRAY_FILTER_USE_BOTH));
    }

    public function values(): self
    {
        return new self(array_values($this->items));
    }

    public function first(?callable $callback = null, mixed $default = null): mixed
    {
        foreach ($this->items as $key => $item) {
            if ($callback === null || $callback($item, $key)) {
                return $item;
            }
        }

        return $default;
    }

    public function firstWhere(string $key, mixed $value): mixed
    {
        return $this->first(static fn (mixed $item): bool => is_array($item) && ($item[$key] ?? null) == $value);
    }

    public function contains(callable $callback): bool
    {
        foreach ($this->items as $key => $item) {
            if ($callback($item, $key)) {
                return true;
            }
        }

        return false;
    }

    public function every(callable $callback): bool
    {
        return !$this->contains(static fn (mixed $item, int|string $key): bool => !$callback($item, $key));
    }

    public function implode(string $glue): string
    {
        return implode($glue, $this->items);
    }

    public function join(string $glue): string
    {
        return $this->implode($glue);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function isNotEmpty(): bool
    {
        return $this->items !== [];
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->items);
    }
}
