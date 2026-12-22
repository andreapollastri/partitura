<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\Result\CallToolResult;
use Partitura\Service\NextStepService;

class NextStepTool extends Tool
{
    public function __construct(protected NextStepService $next)
    {
    }

    public function name(): string
    {
        return 'next-step';
    }

    public function description(): string
    {
        return 'Where the Partitura work stands and what comes next: the story in progress, its next task, the command and the skill that go on, uncommitted files, and what waits for a person. Call it first when a session opens or the user says "go on".';
    }

    public function handler(): callable
    {
        return fn (): CallToolResult => $this->json($this->next->where());
    }
}
