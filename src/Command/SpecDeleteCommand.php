<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SpecService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

#[AsCommand(name: 'partitura:spec-delete', description: 'Remove a spec from the backlog together with its spec and plan files')]
class SpecDeleteCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly SpecService $specs,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');

        if ($this->specs->find($code) === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        $this->specs->delete($code);

        return $this->success('spec_delete_result', [
            'code' => $code,
            'summary' => $this->specs->overview()['summary'],
        ]);
    }
}
