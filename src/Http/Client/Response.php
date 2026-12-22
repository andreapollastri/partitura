<?php

declare(strict_types=1);

namespace Partitura\Http\Client;

use Partitura\Support\Arr;

/**
 * An answer, read to the end. A 404 or a 500 is an answer too.
 */
final class Response
{
    /**
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        private readonly int $status,
        private readonly string $body,
        private readonly array $headers = [],
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function json(?string $key = null, mixed $default = null): mixed
    {
        $decoded = json_decode($this->body, true);

        return $key === null ? $decoded : Arr::get(is_array($decoded) ? $decoded : [], $key, $default);
    }

    public function header(string $name): string
    {
        return implode(', ', $this->headers[strtolower($name)] ?? []);
    }

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function failed(): bool
    {
        return $this->status >= 400;
    }

    public function reason(): string
    {
        return \Symfony\Component\HttpFoundation\Response::$statusTexts[$this->status] ?? '';
    }
}
