<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\AzureDevopsService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:azure-status', description: 'Probe optional Azure DevOps integration (az CLI, azure-devops extension, auth, origin remote)')]
class AzureDevopsStatusCommand extends PartituraCommand
{
    public function __construct(
        private readonly AzureDevopsService $azure,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        return $this->success('azure_status', $this->azure->status());
    }
}
