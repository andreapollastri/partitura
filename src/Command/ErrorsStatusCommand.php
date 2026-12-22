<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\BoogleService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:errors-status', description: 'Probe the production errors integration (setting, tracker, credentials, project)', aliases: ['partitura:boogle-status'])]
class ErrorsStatusCommand extends PartituraCommand
{
    public function __construct(
        private readonly BoogleService $boogle,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        return $this->success('errors_status', $this->boogle->status());
    }
}
