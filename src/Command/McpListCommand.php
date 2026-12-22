<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Mcp\McpCatalog;
use Partitura\Service\Mcp\McpProbe;
use Partitura\Service\Mcp\McpServerService;
use Partitura\Support\App;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

/**
 * The MCP servers of the project, as every coding agent sees them in its own
 * file: one list, each server with the agents that have it. Secrets masked.
 */
#[AsCommand(name: 'partitura:mcp-list', description: 'The MCP servers of the project, across the agents (Claude Code, Cursor, VS Code, Gemini, Junie, Kiro, OpenCode)')]
class McpListCommand extends PartituraCommand
{
    public function __construct(
        private readonly McpServerService $mcp,
        private readonly McpProbe $probe,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('check', null, InputOption::VALUE_NONE, 'Ask every remote (http) server whether it answers, and how many tools it has')
            ->addOption('catalog', null, InputOption::VALUE_NONE, 'Add the servers Partitura can add in one step (partitura:mcp-add --preset=…)')
        ;
    }

    protected function handle(): int
    {
        $servers = $this->mcp->servers();

        if ($this->option('check')) {
            $raw = [];

            foreach ($this->mcp->servers(false) as $server) {
                $raw[$server['name']] = $server;
            }

            foreach ($servers as $index => $server) {
                if ($server['url'] !== null) {
                    $result = $this->probe->probe($server['url'], $raw[$server['name']]['headers'] ?? []);
                    $servers[$index]['check'] = array_intersect_key($result, array_flip(['status', 'http', 'server', 'version', 'tools', 'message']));
                }
            }
        }

        $data = [
            'agents' => $this->mcp->agents(),
            'servers' => $servers,
            'count' => count($servers),
            'partitura' => [
                'stdio' => $this->mcp->partituraDefinition(),
                'http' => filter_var(App::option('mcp.http', true), FILTER_VALIDATE_BOOL) && App::hasRoute('partitura.api.mcp')
                    ? App::url('partitura.api.mcp')
                    : null,
            ],
        ];

        if ($this->option('catalog')) {
            $data['catalog'] = McpCatalog::entries();
        }

        return $this->success('mcp_servers', $data);
    }
}
