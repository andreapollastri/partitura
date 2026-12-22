<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Aikido\AikidoException;
use Partitura\Service\AikidoRegisterWriter;
use Partitura\Service\AikidoService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:aikido-register', description: 'Write the register of the security findings for the client: every finding that is open, resolved, or ignored with its reason')]
class AikidoRegisterCommand extends PartituraCommand
{
    public function __construct(
        private readonly AikidoService $aikido,
        private readonly AikidoRegisterWriter $writer,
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
            $register = $this->aikido->register(true);
        } catch (AikidoException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        }

        $written = $this->writer->write($register);

        return $this->success('aikido_register', [
            'register' => $written['relative'],
            'language' => $this->writer->language(),
            'repository' => $register['repository'],
            'generated_at' => $register['generated_at'],
            'truncated' => $register['truncated'],
            'open' => $register['counts']['open']['all'],
            'resolved' => $register['counts']['resolved']['all'],
            'ignored' => $register['counts']['ignored']['all'],
            'without_reason' => count(array_filter($register['ignored'], static fn (array $entry): bool => trim((string) ($entry['reason'] ?? '')) === '')),
        ]);
    }
}
