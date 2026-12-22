<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Agent\AgentCatalog;
use Partitura\Service\Agent\AgentLogin;
use Partitura\Support\App;
use Partitura\Support\ConsoleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * The runner of a sign-in started from the agent chat: it gives the
 * command line of an agent a terminal for its own sign-in (`claude auth
 * login`, `cursor-agent login`, `codex login`), keeps what it draws for the
 * page to read, and types what the page sends. The dashboard starts it in
 * the background; it leaves when the sign-in ends. Not a command to type —
 * in a terminal, the sign-in of the agent is run as it is: it is hidden
 * from the list.
 */
#[AsCommand(name: 'partitura:agent-login', description: 'Give the sign-in of an agent a terminal the Partitura chat can show (started by the dashboard)', hidden: true)]
class AgentLoginCommand extends ConsoleCommand
{
    public function __construct(
        private readonly AgentLogin $login,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('agent', InputArgument::REQUIRED, 'claude, cursor, or codex')
            ->addOption('max-seconds', null, InputOption::VALUE_OPTIONAL, 'give the sign-in up after this many seconds')
        ;
    }

    protected function handle(): int
    {
        $agent = (string) $this->argument('agent');

        if (!AgentCatalog::has($agent)) {
            $this->error('Not an agent.');

            return self::INVALID;
        }

        if (App::inProduction()) {
            // The chat is never served there; neither is what it starts.
            $this->error('The agent chat does not run in production.');

            return self::FAILURE;
        }

        $limit = $this->option('max-seconds');

        @set_time_limit(0);
        @ignore_user_abort(true);

        return $this->login->run($agent, is_numeric($limit) ? (float) $limit : null);
    }
}
