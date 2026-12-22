<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Partitura\Mcp\PartituraServer;
use Partitura\Mcp\Tool;
use PHPUnit\Framework\Assert;

/**
 * A tool of the MCP server, called as an agent would.
 */
final class McpCall
{
    private function __construct(private readonly CallToolResult $result)
    {
    }

    /**
     * @param class-string<Tool> $tool
     * @param array<string, mixed> $arguments
     */
    public static function tool(string $tool, array $arguments = []): self
    {
        foreach (test()->app(PartituraServer::class)->tools() as $offered) {
            if ($offered instanceof $tool) {
                return new self(($offered->handler())(...$arguments));
            }
        }

        throw new \LogicException($tool.' is not offered.');
    }

    public function text(): string
    {
        return implode("\n", array_map(static fn (mixed $part): string => $part instanceof TextContent ? $part->text : '', $this->result->content));
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        return (array) json_decode($this->text(), true);
    }

    public function assertOk(): self
    {
        return $this->assertHasNoErrors();
    }

    public function assertHasNoErrors(): self
    {
        Assert::assertFalse($this->result->isError, $this->text());

        return $this;
    }

    /**
     * @param list<string> $messages
     */
    public function assertHasErrors(array $messages = []): self
    {
        Assert::assertTrue($this->result->isError, $this->text());

        return $this->assertSee($messages);
    }

    /**
     * @param string|list<string> $texts
     */
    public function assertSee(string|array $texts): self
    {
        foreach ((array) $texts as $text) {
            Assert::assertStringContainsString($text, $this->text());
        }

        return $this;
    }

    /**
     * @param string|list<string> $texts
     */
    public function assertDontSee(string|array $texts): self
    {
        foreach ((array) $texts as $text) {
            Assert::assertStringNotContainsString($text, $this->text());
        }

        return $this;
    }
}
