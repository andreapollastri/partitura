<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Server;
use Mcp\Server\Session\FileSessionStore;
use Partitura\PartituraBundle;
use Partitura\Support\App;

/**
 * The MCP server of Partitura, on the SDK the PHP Foundation and Symfony
 * maintain. One set of tools and two ways in: `partitura:mcp` over the
 * standard input for an agent on this machine, `/partitura/mcp` over HTTP
 * for one elsewhere.
 */
final class PartituraServer
{
    public const NAME = 'partitura';

    private const INSTRUCTIONS = 'Spec-driven product workflow for Symfony. Read the PRD, the backlog, the specs, the plans, and where the work stands. Start with the next-step tool: it says what comes next. Use diagnostics to look into a bug (status and redacted logs). The tools read; what writes goes through the console, `php bin/console partitura:*`.';

    /**
     * @param iterable<Tool> $tools
     */
    public function __construct(private readonly iterable $tools)
    {
    }

    /**
     * @return list<Tool>
     */
    public function tools(): array
    {
        return is_array($this->tools) ? array_values($this->tools) : iterator_to_array($this->tools, false);
    }

    /**
     * @param bool $overHttp a request of a session may reach another PHP process than the one before: what is known of it is kept in a file
     */
    public function build(bool $overHttp = false): Server
    {
        $builder = Server::builder()
            ->setServerInfo('Partitura', PartituraBundle::VERSION)
            ->setInstructions(self::INSTRUCTIONS);

        if ($overHttp) {
            $builder->setSession(new FileSessionStore(App::varPath('partitura/mcp')));
        }

        foreach ($this->tools() as $tool) {
            $builder->addTool(
                handler: $tool->handler(),
                name: $tool->name(),
                description: $tool->description(),
                annotations: new ToolAnnotations(readOnlyHint: true),
                inputSchema: $tool->schema(),
            );
        }

        return $builder->build();
    }
}
