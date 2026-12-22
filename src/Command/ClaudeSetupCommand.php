<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ClaudeSetupService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:claude-setup', description: 'Tell Claude Code where the work stands at every session, and let it run the reading commands without asking')]
class ClaudeSetupCommand extends PartituraCommand
{
    public function __construct(
        private readonly ClaudeSetupService $setup,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('local', null, InputOption::VALUE_NONE, 'Write .claude/settings.local.json (only you) instead of .claude/settings.json (the team)')
            ->addOption('no-hook', null, InputOption::VALUE_NONE, 'Leave out the session-start hook')
            ->addOption('no-permissions', null, InputOption::VALUE_NONE, 'Leave out the permission to run the commands that only read')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Take away what this command added')
        ;
    }

    protected function handle(): int
    {
        $local = (bool) $this->option('local');

        try {
            $result = (bool) $this->option('remove')
                ? $this->setup->remove($local) + ['removed' => true]
                : $this->setup->apply($local, !(bool) $this->option('no-hook'), !(bool) $this->option('no-permissions'));
        } catch (\RuntimeException $exception) {
            return $this->failure('E_PRECONDITION', $exception->getMessage(), $this->exitForCode('E_PRECONDITION'));
        }

        return $this->success('claude_setup', $result);
    }
}
