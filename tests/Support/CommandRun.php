<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * One command and what is expected of it. It runs when something is asked of
 * its result, or when nobody asks any more.
 */
final class CommandRun
{
    private ?int $code = null;

    private string $output = '';

    /** @var list<string> */
    private array $expected = [];

    /** @var list<string> */
    private array $unexpected = [];

    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(private readonly string $command, private readonly array $parameters)
    {
    }

    public function __destruct()
    {
        $this->run();
    }

    public function expectsOutputToContain(string $text): self
    {
        $this->expected[] = $text;

        return $this;
    }

    public function doesntExpectOutputToContain(string $text): self
    {
        $this->unexpected[] = $text;

        return $this;
    }

    public function run(): int
    {
        if ($this->code === null) {
            $this->code = Console::call($this->command, $this->parameters);
            $this->output = Console::output();

            // A table or a long line is broken at the width of the terminal.
            $flat = preg_replace('/\s+/', ' ', $this->output) ?? $this->output;

            foreach ($this->expected as $text) {
                Assert::assertTrue(str_contains($this->output, $text) || str_contains($flat, (string) preg_replace('/\s+/', ' ', $text)), "\"{$text}\" is not in the output of {$this->command}:\n".$this->output);
            }

            foreach ($this->unexpected as $text) {
                Assert::assertStringNotContainsString($text, $this->output);
            }
        }

        return $this->code;
    }

    public function output(): string
    {
        $this->run();

        return $this->output;
    }

    public function assertExitCode(int $code): self
    {
        Assert::assertSame($code, $this->run(), $this->command." answered:\n".$this->output);

        return $this;
    }

    public function assertSuccessful(): self
    {
        return $this->assertExitCode(0);
    }

    public function assertFailed(): self
    {
        Assert::assertNotSame(0, $this->run(), $this->command." answered:\n".$this->output);

        return $this;
    }
}
