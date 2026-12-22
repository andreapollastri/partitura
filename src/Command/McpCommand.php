<?php

declare(strict_types=1);

namespace Partitura\Command;

use Mcp\Server\Transport\StdioTransport;
use Partitura\Mcp\PartituraServer;
use Partitura\Support\ConsoleCommand;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * An agent starts it and speaks to it on the standard input and output:
 * nothing else may be printed there.
 */
#[AsCommand(name: 'partitura:mcp', description: 'Start the MCP server of Partitura on the standard input and output, for an agent on this machine')]
class McpCommand extends ConsoleCommand
{
    public function __construct(private readonly PartituraServer $server)
    {
        parent::__construct();
    }

    protected function handle(): int
    {
        set_time_limit(0);

        return $this->server->build()->run(new StdioTransport());
    }
}
