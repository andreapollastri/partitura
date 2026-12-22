<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:security-register', description: 'Write the register of security findings for the client — open, resolved, ignored with the reason — in the language of the PRD')]
class SecurityRegisterCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('fresh', null, InputOption::VALUE_NONE, 'Ask the scanner again instead of what was read a few minutes ago')
        ;
    }

    protected function handle(): int
    {
        if (($off = $this->scannerOff($this->security)) !== null) {
            return $off;
        }

        try {
            $register = $this->security->register((bool) $this->option('fresh'));
            $written = $this->security->writeRegister($register);
        } catch (\Throwable $e) {
            return $this->failed($this->security, $e);
        }

        return $this->success('security_register', [
            'provider' => $this->security->provider(),
            'path' => $written['relative'],
            'counts' => $register['counts'],
            'truncated' => $register['truncated'],
        ]);
    }
}
