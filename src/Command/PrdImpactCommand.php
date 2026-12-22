<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\PrdImpactService;
use Partitura\Service\PrdService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\PrdIds;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:prd-impact', description: 'Trace PRD ids to the specs that cite them, with the action each spec needs by status')]
class PrdImpactCommand extends PartituraCommand
{
    public function __construct(
        private readonly PrdService $prd,
        private readonly PrdImpactService $impact,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('ids', null, InputOption::VALUE_OPTIONAL, 'Comma-separated PRD ids (FR-004,J-001,NFR-002,Q-001); omit to trace the whole PRD')
        ;
    }

    protected function handle(): int
    {
        if (!$this->prd->exists()) {
            return $this->failure(
                'E_PRECONDITION',
                'PRD file does not exist.',
                $this->exitForCode('E_PRECONDITION'),
                'Run mate-partitura-inception or mate-partitura-adopt first.'
            );
        }

        $ids = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $this->option('ids'))
        ), static fn (string $id): bool => $id !== ''));

        $invalid = array_values(array_filter($ids, static fn (string $id): bool => !PrdIds::isValid($id)));

        if ($invalid !== []) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Invalid PRD id: '.implode(', ', $invalid).'.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Use FR-, J-, NFR-, or Q- ids as written in the PRD, e.g. --ids=FR-004,J-001.'
            );
        }

        return $this->success('prd_impact', $this->impact->analyse($ids));
    }
}
