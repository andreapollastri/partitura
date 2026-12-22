<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Mcp\McpServerService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:mcp-remove', description: 'Remove an MCP server from the agents of the project')]
class McpRemoveCommand extends PartituraCommand
{
    public function __construct(
        private readonly McpServerService $mcp,
        private readonly AuthAuditService $audit,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'The server to remove')
            ->addOption('agent', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only from these agents — from every agent that has it when omitted')
        ;
    }

    protected function handle(): int
    {
        try {
            $removed = $this->mcp->remove((string) $this->argument('name'), (array) $this->option('agent'));
        } catch (\InvalidArgumentException $exception) {
            return $this->failure('E_INVALID_INPUT', $exception->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        if ($removed === []) {
            return $this->failure('E_NOT_FOUND', 'No agent of the project has an MCP server named '.$this->argument('name').'.', $this->exitForCode('E_NOT_FOUND'));
        }

        $this->audit->record('mcp.removed', ['server' => (string) $this->argument('name'), 'agents' => $removed, 'actor' => 'cli']);

        return $this->success('mcp_server_removed', ['name' => (string) $this->argument('name'), 'agents' => $removed]);
    }
}
