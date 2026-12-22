<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ProjectStackService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:stack', description: 'What the project runs on — PHP, Symfony, database, packages, frontend, tooling — and where each version stands in its support window')]
class StackCommand extends PartituraCommand
{
    public function __construct(
        private readonly ProjectStackService $stack,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('only', null, InputOption::VALUE_OPTIONAL, 'Comma-separated sections: project, php, symfony, database, drivers, packages, frontend, tooling, pins')
            ->addOption('no-db', null, InputOption::VALUE_NONE, 'Do not connect to the database to read its version')
        ;
    }

    protected function handle(): int
    {
        $only = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('only')))));
        $unknown = array_values(array_diff($only, ProjectStackService::SECTIONS));

        if ($unknown !== []) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Unknown section: '.implode(', ', $unknown).'.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Sections: '.implode(', ', ProjectStackService::SECTIONS)
            );
        }

        return $this->success('stack', $this->stack->facts($only, !$this->option('no-db')));
    }
}
