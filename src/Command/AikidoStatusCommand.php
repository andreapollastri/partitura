<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\AikidoService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:aikido-status', description: 'Probe the optional Aikido integration (setting, credentials, repository)')]
class AikidoStatusCommand extends PartituraCommand
{
    public function __construct(
        private readonly AikidoService $aikido,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        return $this->success('aikido_status', $this->aikido->status());
    }
}
