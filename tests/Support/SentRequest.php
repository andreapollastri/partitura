<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

/**
 * A request the bundle sent to a service, with the fields of its body.
 *
 * @implements \ArrayAccess<string, mixed>
 */
final class SentRequest implements \ArrayAccess
{
    /**
     * @param array<string, mixed> $options
     */
    public function __construct(private readonly string $method, private readonly string $url, private readonly array $options)
    {
    }

    public function method(): string
    {
        return $this->method;
    }

    public function url(): string
    {
        return $this->url;
    }

    /**
     * @return array<string, list<string>>
     */
    public function headers(): array
    {
        $headers = [];

        foreach ((array) ($this->options['headers'] ?? []) as $line) {
            [$name, $value] = array_pad(explode(':', (string) $line, 2), 2, '');
            $headers[strtolower(trim($name))][] = trim($value);
        }

        return $headers;
    }

    /**
     * @return list<string>
     */
    public function header(string $name): array
    {
        return $this->headers()[strtolower($name)] ?? [];
    }

    public function hasHeader(string $name, ?string $value = null): bool
    {
        $values = $this->header($name);

        return $value === null ? $values !== [] : in_array($value, $values, true);
    }

    public function body(): string
    {
        return is_string($this->options['body'] ?? null) ? $this->options['body'] : '';
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data()[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data()[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('A request that was sent does not change.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('A request that was sent does not change.');
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        if ($this->method === 'GET') {
            parse_str((string) parse_url($this->url, PHP_URL_QUERY), $query);

            return $query;
        }

        $decoded = json_decode($this->body(), true);

        if (is_array($decoded)) {
            return $decoded;
        }

        parse_str($this->body(), $fields);

        return $fields;
    }
}
