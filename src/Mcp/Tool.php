<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;

/**
 * A tool of the MCP server. Every one of them only reads: a transition of
 * the workflow goes through the console, where the hooks run and a person
 * sees it.
 */
abstract class Tool
{
    abstract public function name(): string;

    abstract public function description(): string;

    /**
     * What it takes, as JSON Schema properties by name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function properties(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function required(): array
    {
        return [];
    }

    /**
     * The code that answers: its parameters are named after the properties.
     */
    abstract public function handler(): callable;

    /**
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $schema = ['type' => 'object', 'properties' => $this->properties() ?: new \stdClass()];

        return $this->required() === [] ? $schema : [...$schema, 'required' => $this->required()];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    protected function json(array $data): CallToolResult
    {
        return CallToolResult::success([
            new TextContent((string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)),
        ]);
    }

    protected function error(string $message): CallToolResult
    {
        return CallToolResult::error([new TextContent($message)]);
    }
}
