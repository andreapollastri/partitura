<?php

declare(strict_types=1);

namespace Partitura\Service\Agent;

use Partitura\Service\Agent\Drivers\AgentDriver;
use Partitura\Service\Agent\Drivers\ClaudeDriver;
use Partitura\Service\Agent\Drivers\CodexDriver;
use Partitura\Service\Agent\Drivers\CursorDriver;

/**
 * The driver of each agent. A new one per turn or per process: a driver
 * remembers what its turn gathered.
 */
class AgentDrivers
{
    public function make(string $agent): AgentDriver
    {
        return match ($agent) {
            AgentCatalog::CURSOR => new CursorDriver(),
            AgentCatalog::CODEX => new CodexDriver(),
            default => new ClaudeDriver(),
        };
    }
}
