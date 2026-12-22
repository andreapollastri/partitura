<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\Result\CallToolResult;
use Partitura\Service\SpecService;

class SpecShowTool extends Tool
{
    public function __construct(protected SpecService $specs)
    {
    }

    public function name(): string
    {
        return 'spec-show';
    }

    public function description(): string
    {
        return 'Show a Partitura spec by code (e.g. US-001) including its implementation plan tasks and working directory.';
    }

    public function properties(): array
    {
        return ['code' => ['type' => 'string', 'description' => 'Spec code, e.g. US-001']];
    }

    public function required(): array
    {
        return ['code'];
    }

    public function handler(): callable
    {
        return function (string $code): CallToolResult {
            $data = trim($code) === '' ? null : $this->specs->show(trim($code));

            return $data === null ? $this->error("Spec {$code} not found.") : $this->json($data);
        };
    }
}
