<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Aikido\AikidoException;
use Partitura\Service\AikidoService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:aikido-push', description: 'Tell Aikido the decisions it was not told yet: ignore the waived findings with their reason, leave a note on the ones in the backlog')]
class AikidoPushCommand extends PartituraCommand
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

        if (!$this->aikido->pushesDecisions()) {
            return $this->failure(
                'E_PRECONDITION',
                'This project keeps its decisions to itself.',
                $this->exitForCode('E_PRECONDITION'),
                'Remove PARTITURA_AIKIDO_PUSH_DECISIONS=false from .env.local to tell Aikido.'
            );
        }

        try {
            $result = $this->aikido->push();
        } catch (AikidoException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        }

        $refused = array_values(array_filter($result['aikido'], static fn (array $told): bool => !$told['sent']));

        if ($refused !== []) {
            // The one that stopped the rest says the most: it is the last.
            $last = $refused[count($refused) - 1];

            return $this->failure('E_CONNECTOR', $last['error'], $this->exitForCode('E_CONNECTOR'), $last['hint'] ?? null, $result);
        }

        return $this->success('aikido_push', $result);
    }
}
