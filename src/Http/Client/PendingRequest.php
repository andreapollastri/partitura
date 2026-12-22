<?php

declare(strict_types=1);

namespace Partitura\Http\Client;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * A request being put together.
 */
final class PendingRequest
{
    /** @var array<string, string> */
    private array $headers = [];

    /** @var array<string, mixed> */
    private array $options = [];

    private bool $later = false;

    private bool $form = false;

    private ?ResponseInterface $started = null;

    /**
     * @param array<string, string|int> $headers
     */
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            $this->headers[$name] = (string) $value;
        }

        return $this;
    }

    public function withToken(#[\SensitiveParameter] string $token, string $type = 'Bearer'): self
    {
        return $this->withHeaders(['Authorization' => trim($type.' '.$token)]);
    }

    public function withBasicAuth(string $username, #[\SensitiveParameter] string $password): self
    {
        $this->options['auth_basic'] = [$username, $password];

        return $this;
    }

    public function withUserAgent(string $name): self
    {
        return $this->withHeaders(['User-Agent' => $name]);
    }

    public function acceptJson(): self
    {
        return $this->withHeaders(['Accept' => 'application/json']);
    }

    public function asJson(): self
    {
        $this->form = false;

        return $this;
    }

    public function asForm(): self
    {
        $this->form = true;

        return $this;
    }

    public function timeout(int|float $seconds): self
    {
        $this->options['timeout'] = (float) $seconds;
        $this->options['max_duration'] = (float) $seconds;

        return $this;
    }

    /**
     * How long to wait for the first byte.
     */
    public function connectTimeout(int|float $seconds): self
    {
        $this->options['max_connect_duration'] = (float) $seconds;

        return $this;
    }

    public function withoutRedirecting(): self
    {
        $this->options['max_redirects'] = 0;

        return $this;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function get(string $url, array $query = []): Response|self
    {
        return $this->send('GET', $url, $query === [] ? [] : ['query' => $query]);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function post(string $url, array $data = []): Response|self
    {
        return $this->send('POST', $url, $this->payload($data));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function put(string $url, array $data = []): Response|self
    {
        return $this->send('PUT', $url, $this->payload($data));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function patch(string $url, array $data = []): Response|self
    {
        return $this->send('PATCH', $url, $this->payload($data));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function delete(string $url, array $data = []): Response|self
    {
        return $this->send('DELETE', $url, $data === [] ? [] : $this->payload($data));
    }

    /**
     * @param array{query?: array<string, mixed>, json?: mixed, form_params?: array<string, mixed>, body?: string} $with
     */
    public function send(string $method, string $url, array $with = []): Response|self
    {
        $options = $this->options + ['headers' => $this->headers];

        // Symfony 7.4 knows it; before, `timeout` is what there is.
        if (!array_key_exists('max_connect_duration', HttpClientInterface::OPTIONS_DEFAULTS)) {
            unset($options['max_connect_duration']);
        }

        if (($with['query'] ?? []) !== []) {
            $options['query'] = $with['query'];
        }

        if (array_key_exists('json', $with)) {
            $options['json'] = $with['json'];
        } elseif (array_key_exists('form_params', $with)) {
            $options['body'] = $with['form_params'];
        } elseif (array_key_exists('body', $with)) {
            $options['body'] = $with['body'];
        }

        try {
            $this->started = Http::client()->request($method, $url, $options);
        } catch (TransportExceptionInterface $exception) {
            throw new ConnectionException($exception->getMessage(), 0, $exception);
        }

        return $this->later ? $this : $this->answer();
    }

    /**
     * Sent, and read when the pool asks for it.
     */
    public function later(): self
    {
        $this->later = true;

        return $this;
    }

    public function answer(): Response
    {
        if ($this->started === null) {
            throw new ConnectionException('The request was never sent.');
        }

        try {
            return new Response($this->started->getStatusCode(), $this->started->getContent(false), $this->started->getHeaders(false));
        } catch (TransportExceptionInterface $exception) {
            throw new ConnectionException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        return $this->form ? ['form_params' => $data] : ['json' => $data === [] ? new \stdClass() : $data];
    }
}
