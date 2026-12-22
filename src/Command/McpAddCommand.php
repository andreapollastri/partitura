<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Mcp\McpCatalog;
use Partitura\Service\Mcp\McpServerService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Add an MCP server to the project, in the file of every agent at once — or
 * of the agents named. A preset of the catalog, Partitura itself, or any
 * server: a command (stdio) or a URL (http).
 */
#[AsCommand(name: 'partitura:mcp-add', description: 'Add an MCP server to the agents of the project (.mcp.json, .cursor/mcp.json, .vscode/mcp.json, …)')]
class McpAddCommand extends PartituraCommand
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
            ->addArgument('name', InputArgument::OPTIONAL, 'The name the agents show (letters, digits, . _ -); the preset\'s key when omitted')
            ->addOption('preset', null, InputOption::VALUE_OPTIONAL, 'A server of the catalog: linear, github, sentry, notion, figma, context7, playwright, yerd, lerd — or partitura')
            ->addOption('url', null, InputOption::VALUE_OPTIONAL, 'A remote server: its http(s) address')
            ->addOption('transport', null, InputOption::VALUE_OPTIONAL, 'http (default for --url), sse, or stdio')
            ->addOption('command', null, InputOption::VALUE_OPTIONAL, 'A local server: the command that starts it (npx, php, docker, uvx, …)')
            ->addOption('arg', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'An argument of the command, once per argument, in order')
            ->addOption('env-var', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'KEY=value for a local server; for a secret prefer a reference to a variable of the developer')
            ->addOption('header', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Name: value for a remote server; for a secret prefer a reference to a variable of the developer')
            ->addOption('agent', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'claude, cursor, vscode, gemini, junie, kiro, opencode — every agent of the project when omitted')
        ;
    }

    protected function handle(): int
    {
        $preset = strtolower(trim((string) $this->option('preset')));

        if ($preset === 'partitura') {
            $definition = $this->mcp->partituraDefinition();
        } elseif ($preset !== '') {
            $definition = McpCatalog::definition($preset);

            if ($definition === null) {
                return $this->failure('E_INVALID_INPUT', "Unknown preset: {$preset}.", $this->exitForCode('E_INVALID_INPUT'), 'Presets: partitura, '.implode(', ', array_keys(McpCatalog::entries())).'.');
            }
        } else {
            $definition = [
                'transport' => $this->option('transport') ?: null,
                'command' => $this->option('command'),
                'args' => (array) $this->option('arg'),
                'url' => $this->option('url'),
                'env' => implode("\n", (array) $this->option('env-var')),
                'headers' => implode("\n", (array) $this->option('header')),
            ];

            if ($definition['transport'] === null) {
                unset($definition['transport']);
            }
        }

        $name = trim((string) $this->argument('name')) ?: $preset;

        try {
            $agents = $this->mcp->add($name, $definition, (array) $this->option('agent'));
        } catch (\InvalidArgumentException $exception) {
            return $this->failure('E_INVALID_INPUT', $exception->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        $this->audit->record('mcp.added', ['server' => $name, 'agents' => $agents, 'actor' => 'cli']);

        return $this->success('mcp_server_added', [
            'name' => $name,
            'agents' => $agents,
            'files' => array_map(static fn (string $agent): string => McpServerService::AGENTS[$agent]['path'], $agents),
            'hint' => 'Restart the agent, or reload its MCP servers (/mcp in Claude Code), to pick it up. A hosted server asks for a sign-in the first time.',
        ]);
    }
}
