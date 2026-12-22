<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\Result\CallToolResult;
use Partitura\Service\SpecService;

class BacklogListTool extends Tool
{
    public function __construct(protected SpecService $specs)
    {
    }

    public function name(): string
    {
        return 'backlog-list';
    }

    public function description(): string
    {
        return 'List Partitura backlog specs with optional status filter. Returns spec codes, titles, priorities, workflow status, and the PRD ids each spec cites — never the bodies: read one spec with the spec tool.';
    }

    public function properties(): array
    {
        return [
            'status' => ['type' => 'string', 'description' => 'Optional workflow status filter (TODO, PLANNED, etc.)'],
            'open' => ['type' => 'boolean', 'description' => 'Leave out the stories already done: they are counted in the summary'],
            'tldr' => ['type' => 'boolean', 'description' => 'Add each story in one line'],
            'limit' => ['type' => 'integer', 'description' => 'List only the first N stories'],
        ];
    }

    public function handler(): callable
    {
        return fn (?string $status = null, bool $open = false, bool $tldr = false, int $limit = 0): CallToolResult => $this->json(
            $this->specs->overview($status ?: null, $tldr, $open, $limit > 0 ? $limit : null),
        );
    }
}
