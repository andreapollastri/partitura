<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

/**
 * Rows a test looks into.
 *
 * @implements \ArrayAccess<array-key, mixed>
 * @implements \IteratorAggregate<array-key, mixed>
 */
final class Rows implements \ArrayAccess, \Countable, \IteratorAggregate
{
    /** @var array<array-key, mixed> */
    private readonly array $rows;

    /**
     * @param iterable<array-key, mixed> $rows
     */
    public function __construct(iterable $rows = [])
    {
        $this->rows = is_array($rows) ? $rows : iterator_to_array($rows);
    }

    public function keyBy(string|callable $key): self
    {
        return new self(array_combine(array_map(fn (mixed $row): mixed => $this->read($row, $key), $this->rows), $this->rows));
    }

    public function pluck(string $value, ?string $key = null): self
    {
        $values = array_map(fn (mixed $row): mixed => $this->read($row, $value), $this->rows);

        return new self($key === null ? array_values($values) : array_combine(array_map(fn (mixed $row): mixed => $this->read($row, $key), $this->rows), $values));
    }

    public function where(string $key, mixed $value): self
    {
        return new self(array_filter($this->rows, fn (mixed $row): bool => $this->read($row, $key) == $value));
    }

    public function firstWhere(string $key, mixed $value): mixed
    {
        return $this->where($key, $value)->first();
    }

    public function filter(?callable $callback = null): self
    {
        return new self($callback === null ? array_filter($this->rows) : array_filter($this->rows, $callback, \ARRAY_FILTER_USE_BOTH));
    }

    public function map(callable $callback): self
    {
        return new self(array_combine(array_keys($this->rows), array_map($callback, $this->rows, array_keys($this->rows))));
    }

    public function mapWithKeys(callable $callback): self
    {
        $rows = [];

        foreach ($this->rows as $key => $row) {
            $rows = $callback($row, $key) + $rows;
        }

        return new self(array_reverse($rows, true));
    }

    public function sortBy(string|callable $key): self
    {
        $rows = $this->rows;
        uasort($rows, fn (mixed $a, mixed $b): int => $this->read($a, $key) <=> $this->read($b, $key));

        return new self($rows);
    }

    public function sort(): self
    {
        $rows = $this->rows;
        asort($rows);

        return new self($rows);
    }

    public function unique(): self
    {
        return new self(array_unique($this->rows, \SORT_REGULAR));
    }

    public function values(): self
    {
        return new self(array_values($this->rows));
    }

    public function keys(): self
    {
        return new self(array_keys($this->rows));
    }

    public function first(?callable $callback = null): mixed
    {
        foreach ($this->rows as $key => $row) {
            if ($callback === null || $callback($row, $key)) {
                return $row;
            }
        }

        return null;
    }

    public function last(?callable $callback = null): mixed
    {
        return (new self(array_reverse($this->rows, true)))->first($callback);
    }

    public function search(mixed $wanted): int|string|false
    {
        foreach ($this->rows as $key => $row) {
            if ($wanted instanceof \Closure ? $wanted($row, $key) : $row == $wanted) {
                return $key;
            }
        }

        return false;
    }

    public function contains(mixed $wanted): bool
    {
        return $this->search($wanted) !== false;
    }

    public function every(callable $callback): bool
    {
        return $this->filter($callback)->count() === $this->count();
    }

    public function sum(): int|float
    {
        return array_sum($this->rows);
    }

    public function implode(string $glue): string
    {
        return implode($glue, $this->rows);
    }

    public function has(int|string $key): bool
    {
        return array_key_exists($key, $this->rows);
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->rows;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return $this->rows;
    }

    public function count(): int
    {
        return count($this->rows);
    }

    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->rows);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->rows[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->rows[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('These rows are read only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('These rows are read only.');
    }

    private function read(mixed $row, string|callable $key): mixed
    {
        if (!is_string($key)) {
            return $key($row);
        }

        foreach (explode('.', $key) as $step) {
            $row = is_object($row) ? ($row->{$step} ?? null) : ($row[$step] ?? null);
        }

        return $row;
    }
}
