<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Aikido\AikidoException;
use Partitura\Service\AikidoService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:aikido-scan', description: 'Ask Aikido to scan this repository again (dependencies, code, infrastructure, secrets)')]
class AikidoScanCommand extends PartituraCommand
{
    public function __construct(
        private readonly AikidoService $aikido,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        if (!$this->config->aikidoEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Aikido is off for this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --aikido=YES'
            );
        }

        try {
            $result = $this->aikido->scan();
        } catch (AikidoException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        }

        return $this->success('aikido_scan', array_merge($result, [
            'hint' => 'The scan runs at Aikido and takes a few minutes. Read the result with: php bin/console partitura:aikido-issues',
        ]));
    }
}
