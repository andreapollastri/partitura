<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

use Partitura\Http\Client\ConnectionException;
use Partitura\Http\Client\Http;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The services outside, in a test: what each address answers, and what was
 * asked of them. An address nobody spoke for cannot be reached.
 */
final class FakeHttp
{
    /** @var list<array{0: string, 1: mixed}> */
    private static array $answers = [];

    /** @var list<SentRequest> */
    private static array $sent = [];

    public static function reset(): void
    {
        self::$answers = [];
        self::$sent = [];
        Http::use(new MockHttpClient(self::answer(...)));
    }

    /**
     * Answers by address (`*` stands for anything), or a function that is
     * given the request. With nothing, every address answers an empty 200.
     *
     * @param array<string, mixed>|callable(SentRequest): mixed|null $answers
     */
    public static function fake(array|callable|null $answers = null): void
    {
        if (!is_array($answers)) {
            $answers = ['*' => $answers ?? new FakeAnswer('')];
        }

        foreach ($answers as $pattern => $answer) {
            self::$answers[] = [(string) $pattern, $answer];
        }
    }

    /**
     * @param array<array-key, mixed>|string|null $body
     * @param array<string, string> $headers
     */
    public static function response(array|string|null $body = null, int $status = 200, array $headers = []): FakeAnswer
    {
        return new FakeAnswer($body, $status, $headers);
    }

    public static function sequence(): FakeSequence
    {
        return new FakeSequence();
    }

    public static function recorded(?callable $which = null): Rows
    {
        return new Rows(array_map(
            static fn (SentRequest $request): array => [$request],
            array_values(array_filter(self::$sent, static fn (SentRequest $request): bool => $which === null || $which($request))),
        ));
    }

    public static function assertSent(callable $which): void
    {
        Assert::assertNotSame(0, self::recorded($which)->count(), "No such request was sent. Sent:\n".implode("\n", array_map(static fn (SentRequest $request): string => $request->method().' '.$request->url().' '.$request->body(), self::$sent)));
    }

    public static function assertNotSent(callable $which): void
    {
        Assert::assertSame(0, self::recorded($which)->count(), 'Such a request was sent.');
    }

    public static function assertNothingSent(): void
    {
        self::assertSentCount(0);
    }

    public static function assertSentCount(int $count): void
    {
        Assert::assertCount($count, self::$sent, implode("\n", array_map(static fn (SentRequest $request): string => $request->method().' '.$request->url(), self::$sent)));
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function answer(string $method, string $url, array $options): MockResponse
    {
        // Symfony encodes what a person reads better plain.
        $request = new SentRequest($method, $url, $options);
        $answer = null;

        foreach (self::$answers as [$pattern, $given]) {
            if (!self::matches($pattern, $url)) {
                continue;
            }

            try {
                $answer = $given instanceof FakeSequence ? $given->next() : ($given instanceof \Closure ? $given($request) : $given);
            } catch (ConnectionException $exception) {
                self::$sent[] = $request;

                throw new TransportException($exception->getMessage(), 0, $exception);
            }

            if ($answer !== null) {
                break;
            }
        }

        if ($answer === null) {
            throw new TransportException('Could not resolve host: '.parse_url($url, PHP_URL_HOST));
        }

        self::$sent[] = $request;

        return match (true) {
            $answer instanceof FakeAnswer => $answer->response(),
            is_int($answer) => (new FakeAnswer('', $answer))->response(),
            default => (new FakeAnswer($answer))->response(),
        };
    }

    private static function matches(string $pattern, string $url): bool
    {
        $pattern = str_replace('\*', '.*', preg_quote($pattern, '#'));

        return preg_match('#^(https?://)?'.$pattern.'\z#s', $url) === 1 || preg_match('#^(https?://)?'.$pattern.'\z#s', urldecode($url)) === 1;
    }
}
