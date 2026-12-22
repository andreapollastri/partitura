<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SelfUpdateService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Partitura's own updates: `status`, `check` against Packagist, `apply`
 * within the constraint of composer.json (`--force` reinstalls and refreshes
 * even when nothing is newer), and `auto --on|--off` for the nightly run,
 * whose line for the crontab it gives.
 */
#[AsCommand(name: 'partitura:self-update', description: 'Check for and install updates of Partitura (nightly when turned on)')]
class SelfUpdateCommand extends PartituraCommand
{
    public function __construct(
        private readonly SelfUpdateService $updates,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'status, check, apply, or auto', 'status')
            ->addOption('force', null, InputOption::VALUE_NONE, 'apply even when nothing is newer: reinstall and refresh')
            ->addOption('nightly', null, InputOption::VALUE_NONE, 'apply as the scheduled run (only when automatic updates are on, and the lock file is clean)')
            ->addOption('on', null, InputOption::VALUE_NONE, 'auto: turn the nightly update on')
            ->addOption('off', null, InputOption::VALUE_NONE, 'auto: turn the nightly update off')
        ;
    }

    protected function handle(): int
    {
        $action = strtolower((string) $this->argument('action'));

        $state = match ($action) {
            'status' => $this->updates->state(),
            'check' => $this->updates->check(),
            'apply' => $this->updates->apply((bool) $this->option('force'), (bool) $this->option('nightly')),
            'auto' => $this->auto($this->updates),
            default => null,
        };

        if ($state === null) {
            return $this->failure(
                'E_INVALID_INPUT',
                $action === 'auto' ? 'auto needs --on or --off.' : "Unknown action {$action}.",
                $this->exitForCode('E_INVALID_INPUT'),
                'php bin/console partitura:self-update status|check|apply [--force]|auto --on|--off'
            );
        }

        $data = [
            'current' => $state['current'],
            'constraint' => $state['constraint'] ?? $this->updates->constraint(),
            'latest' => $state['latest'],
            'update_available' => $state['update_available'],
            'target' => $state['target'],
            'major' => $state['major'],
            'checked_at' => $state['checked_at'],
            'auto' => $state['auto'],
            'nightly_at' => $state['auto'] ? $this->updates->nightlyTime() : null,
            'cron' => $state['auto'] ? $this->updates->cronLine() : null,
            'status' => $state['status'],
            'message' => $state['message'] ?? $state['check_error'],
            'lock_changed' => $state['lock_changed'],
            'log' => $this->updates->logPath(),
        ];

        if ($action === 'check' && $state['check_error'] !== null) {
            return $this->failure('E_UNAVAILABLE', (string) $state['check_error'], 1, 'Check the network, or try again later.', $data);
        }

        if ($action === 'apply' && $state['status'] === 'failed') {
            return $this->failure('E_UPDATE_FAILED', (string) $state['message'], 1, 'The log has the output: '.$this->updates->logPath(), $data);
        }

        if ($action === 'apply' && $state['status'] === 'done' && $state['lock_changed']) {
            $data['hint'] = 'composer.lock changed: commit it, so the team and CI install the same version.';
        }

        return $this->success('self_update', $data);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function auto(SelfUpdateService $updates): ?array
    {
        if ($this->option('on') === $this->option('off')) {
            return null;
        }

        return $updates->setAutomatic((bool) $this->option('on'));
    }
}
