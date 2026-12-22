<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * What a service answers in a test.
 */
final class FakeAnswer
{
    /**
     * @param array<array-key, mixed>|string|null $body
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly array|string|null $body = null,
        private readonly int $status = 200,
        private readonly array $headers = [],
    ) {
    }

    public function response(): MockResponse
    {
        $headers = $this->headers;

        if (is_array($this->body)) {
            $headers += ['Content-Type' => 'application/json'];
        }

        return new MockResponse(is_array($this->body) ? (string) json_encode($this->body) : (string) $this->body, [
            'http_code' => $this->status,
            'response_headers' => $headers,
        ]);
    }
}
