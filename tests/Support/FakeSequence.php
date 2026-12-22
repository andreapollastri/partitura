<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

/**
 * One answer after the other, to requests for the same address.
 */
final class FakeSequence
{
    /** @var list<FakeAnswer> */
    private array $answers = [];

    private ?FakeAnswer $last = null;

    /**
     * @param array<array-key, mixed>|string|null $body
     * @param array<string, string> $headers
     */
    public function push(array|string|null $body = null, int $status = 200, array $headers = []): self
    {
        $this->answers[] = new FakeAnswer($body, $status, $headers);

        return $this;
    }

    public function pushStatus(int $status): self
    {
        return $this->push('', $status);
    }

    public function whenEmpty(FakeAnswer $answer): self
    {
        $this->last = $answer;

        return $this;
    }

    public function next(): FakeAnswer
    {
        return array_shift($this->answers) ?? $this->last ?? throw new \OutOfBoundsException('A request was sent, and the sequence has no answer left.');
    }
}
