<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Agent\AgentRunner;
use Partitura\Service\Agent\AgentStore;
use Partitura\Support\App;
use Partitura\Support\ConsoleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * The runner of one conversation of the agent chat. The dashboard starts
 * it in the background when a message is sent and no runner is there; it
 * leaves by itself when nothing is asked of it for a while. Not a command
 * to type: it is hidden from the list.
 */
#[AsCommand(name: 'partitura:agent-run', description: 'Drive the agent of one conversation of the Partitura chat (started by the dashboard)', hidden: true)]
class AgentRunCommand extends ConsoleCommand
{
    public function __construct(
        private readonly AgentRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('conversation', InputArgument::REQUIRED, 'the id of the conversation')
            ->addOption('once', null, InputOption::VALUE_NONE, 'leave as soon as nothing runs and nothing is asked')
            ->addOption('max-seconds', null, InputOption::VALUE_OPTIONAL, 'stop whatever runs after this many seconds')
        ;
    }

    protected function handle(): int
    {
        $id = (string) $this->argument('conversation');

        if (!AgentStore::valid($id)) {
            $this->error('Not a conversation.');

            return self::INVALID;
        }

        if (App::inProduction()) {
            // The chat is never served there; neither is its runner.
            $this->error('The agent chat does not run in production.');

            return self::FAILURE;
        }

        $limit = $this->option('max-seconds');

        // The agent may work for hours: this process is not one to time out.
        @set_time_limit(0);
        @ignore_user_abort(true);

        return $this->runner->run($id, (bool) $this->option('once'), is_numeric($limit) ? (float) $limit : null);
    }
}
