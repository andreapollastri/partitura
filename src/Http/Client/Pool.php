<?php

declare(strict_types=1);

namespace Partitura\Http\Client;

final class Pool
{
    /** @var array<string, PendingRequest> */
    private array $requests = [];

    public function as(string $name): PendingRequest
    {
        return $this->requests[$name] = (new PendingRequest())->later();
    }

    /**
     * @return array<string, Response|ConnectionException>
     */
    public function answers(): array
    {
        $answers = [];

        // All of them are on their way already; reading one waits for it.
        foreach ($this->requests as $name => $request) {
            try {
                $answers[$name] = $request->answer();
            } catch (ConnectionException $exception) {
                $answers[$name] = $exception;
            }
        }

        return $answers;
    }
}
