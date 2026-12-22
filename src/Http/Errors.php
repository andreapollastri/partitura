<?php

declare(strict_types=1);

namespace Partitura\Http;

/**
 * What is wrong with a form that was sent, by field.
 */
final class Errors
{
    /**
     * @param array<string, string> $messages
     */
    public function __construct(private readonly array $messages = [])
    {
    }

    public function any(): bool
    {
        return $this->messages !== [];
    }

    public function has(string $field): bool
    {
        return isset($this->messages[$field]);
    }

    public function first(?string $field = null): string
    {
        return $field === null ? (array_values($this->messages)[0] ?? '') : ($this->messages[$field] ?? '');
    }
}
