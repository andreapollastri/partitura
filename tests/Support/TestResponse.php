<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

use Partitura\Support\Arr;
use Partitura\Tests\TestCase;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * What a page answered, and what is asked of it.
 */
final class TestResponse
{
    public readonly ResponseHeaderBag $headers;

    private ?string $streamed = null;

    public function __construct(public readonly Response $response, private readonly TestCase $test, private readonly ?\Throwable $thrown = null)
    {
        $this->headers = $response->headers;
    }

    public function status(): int
    {
        return $this->response->getStatusCode();
    }

    public function getStatusCode(): int
    {
        return $this->status();
    }

    public function getContent(): string
    {
        $content = $this->response->getContent();

        return is_string($content) ? $content : $this->streamedContent();
    }

    /**
     * What a download, or an answer sent in pieces, sends.
     */
    public function streamedContent(): string
    {
        if ($this->streamed === null) {
            ob_start(static fn (string $piece): string => '', 1);
            ob_end_clean();
            $sent = '';
            ob_start(static function (string $piece) use (&$sent): string {
                $sent .= $piece;

                return '';
            });
            $this->response->sendContent();
            ob_end_clean();
            $this->streamed = $sent;
        }

        return $this->streamed;
    }

    public function json(?string $key = null): mixed
    {
        $decoded = json_decode($this->getContent(), true);
        Assert::assertSame(JSON_ERROR_NONE, json_last_error(), "Not JSON:\n".mb_substr($this->getContent(), 0, 1000));

        return $key === null ? $decoded : Arr::get((array) $decoded, $key);
    }

    public function assertStatus(int $status): self
    {
        Assert::assertSame($status, $this->status(), 'The page answered '.$this->status().":\n".$this->summary());

        return $this;
    }

    public function assertOk(): self
    {
        return $this->assertStatus(200);
    }

    public function assertCreated(): self
    {
        return $this->assertStatus(201);
    }

    public function assertSuccessful(): self
    {
        Assert::assertTrue($this->response->isSuccessful(), 'The page answered '.$this->status().":\n".$this->summary());

        return $this;
    }

    public function assertNotFound(): self
    {
        return $this->assertStatus(404);
    }

    public function assertForbidden(): self
    {
        return $this->assertStatus(403);
    }

    public function assertUnauthorized(): self
    {
        return $this->assertStatus(401);
    }

    public function assertRedirect(?string $address = null): self
    {
        Assert::assertTrue($this->response->isRedirection(), 'The page answered '.$this->status()." instead of leading elsewhere:\n".$this->summary());

        if ($address !== null) {
            $plain = static fn (string $url): string => (string) preg_replace('#^http://localhost(?=/|$)#', '', $url);
            Assert::assertSame($plain($address), $plain((string) $this->headers->get('Location')));
        }

        return $this;
    }

    /**
     * @param string|list<string> $texts
     */
    public function assertSee(string|array $texts, bool $escape = true): self
    {
        foreach ((array) $texts as $text) {
            $text = $escape ? htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE) : $text;
            Assert::assertTrue(str_contains($this->getContent(), $text), "\"{$text}\" is not in the page:\n".$this->summary());
        }

        return $this;
    }

    /**
     * @param string|list<string> $texts
     */
    public function assertDontSee(string|array $texts, bool $escape = true): self
    {
        foreach ((array) $texts as $text) {
            $text = $escape ? htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE) : $text;
            Assert::assertFalse(str_contains($this->getContent(), $text), "\"{$text}\" is in the page.");
        }

        return $this;
    }

    /**
     * @param list<string> $texts
     */
    public function assertSeeInOrder(array $texts, bool $escape = true): self
    {
        $content = $this->getContent();
        $at = 0;

        foreach ($texts as $text) {
            $text = $escape ? htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE) : $text;
            $found = strpos($content, $text, $at);
            Assert::assertNotFalse($found, "\"{$text}\" does not follow in the page.");
            $at = (int) $found + strlen($text);
        }

        return $this;
    }

    public function assertHeader(string $name, ?string $value = null): self
    {
        Assert::assertTrue($this->headers->has($name), "No {$name} header.");

        if ($value !== null) {
            // Symfony writes the names of the charsets its own way.
            Assert::assertSame(strtolower($value), strtolower(implode(', ', array_map('strval', $this->headers->all($name)))));
        }

        return $this;
    }

    public function assertHeaderMissing(string $name): self
    {
        Assert::assertFalse($this->headers->has($name), "There is a {$name} header.");

        return $this;
    }

    public function assertJsonPath(string $path, mixed $expected): self
    {
        $found = Arr::get((array) $this->json(), $path);

        if ($expected instanceof \Closure) {
            Assert::assertTrue($expected($found), $path.' is '.json_encode($found));
        } else {
            Assert::assertSame($expected, $found, $path);
        }

        return $this;
    }

    public function assertJsonMissingPath(string $path): self
    {
        $missing = new \stdClass();
        Assert::assertSame($missing, Arr::get((array) $this->json(), $path, $missing), $path.' is there.');

        return $this;
    }

    public function assertJsonCount(int $count, ?string $path = null): self
    {
        Assert::assertCount($count, (array) $this->json($path));

        return $this;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function assertJsonFragment(array $data): self
    {
        foreach ($data as $key => $value) {
            $fragment = substr((string) json_encode([$key => $value], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 1, -1);
            Assert::assertStringContainsString($fragment, (string) json_encode($this->json(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return $this;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function assertExactJson(array $data): self
    {
        Assert::assertEquals($data, $this->json());

        return $this;
    }

    /**
     * @param array<array-key, mixed> $structure
     */
    public function assertJsonStructure(array $structure, mixed $data = null): self
    {
        $data ??= $this->json();

        foreach ($structure as $key => $value) {
            if (is_array($value) && $key === '*') {
                foreach ((array) $data as $item) {
                    $this->assertJsonStructure($value, $item);
                }
            } elseif (is_array($value)) {
                Assert::assertArrayHasKey($key, (array) $data);
                $this->assertJsonStructure($value, ((array) $data)[$key]);
            } else {
                Assert::assertArrayHasKey($value, (array) $data);
            }
        }

        return $this;
    }

    public function assertSessionHas(string $key, mixed $value = null): self
    {
        $kept = $this->test->session()->get($key);
        Assert::assertNotNull($kept, "Nothing in the session under {$key}.");

        if ($value instanceof \Closure) {
            Assert::assertTrue($value($kept), $key.' is '.json_encode($kept));
        } elseif ($value !== null) {
            Assert::assertEquals($value, $kept);
        }

        return $this;
    }

    public function assertSessionMissing(string $key): self
    {
        Assert::assertNull($this->test->session()->get($key), "{$key} is in the session.");

        return $this;
    }

    /**
     * @param string|list<string> $keys
     */
    public function assertSessionHasErrors(string|array $keys): self
    {
        $errors = $this->test->session()->errors();

        foreach ((array) $keys as $key) {
            Assert::assertTrue($errors->has($key), "No error of {$key} in the session.");
        }

        return $this;
    }

    private function summary(): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) preg_replace('~<(style|script)\b.*?</\1>~s', '', $this->getContent())))));

        if ($this->thrown !== null) {
            $text = $this->thrown::class.': '.$this->thrown->getMessage().' in '.$this->thrown->getFile().':'.$this->thrown->getLine()."\n".$text;
        }

        return mb_substr($text, 0, 2500);
    }
}
