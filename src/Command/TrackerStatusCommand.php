<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Tracker\TrackerException;
use Partitura\Service\TrackerService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:tracker-status', description: 'Show the configured project tracker, its status map, and which specs are linked')]
class TrackerStatusCommand extends PartituraCommand
{
    public function __construct(
        private readonly TrackerService $tracker,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('ping', null, InputOption::VALUE_NONE, 'Also call the provider to verify credentials and the target board/project')
        ;
    }

    protected function handle(): int
    {
        try {
            return $this->success('tracker-status', $this->tracker->status((bool) $this->option('ping')));
        } catch (TrackerException $exception) {
            return $this->failure(
                'E_CONNECTOR',
                $exception->getMessage(),
                $this->exitForCode('E_CONNECTOR')
            );
        }
    }
}
