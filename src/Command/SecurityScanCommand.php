<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:security-scan', description: 'Ask the scanner (Aikido or Hackly) to scan this repository again; the findings change when it is done')]
class SecurityScanCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('depth', null, InputOption::VALUE_OPTIONAL, 'Hackly only: quick, standard (default), or deep')
            ->addOption('include-targets', null, InputOption::VALUE_NONE, 'Hackly only: deep-scan the domains linked to the repository too')
        ;
    }

    protected function handle(): int
    {
        if (($off = $this->scannerOff($this->security)) !== null) {
            return $off;
        }

        try {
            $profile = trim((string) $this->option('depth'));

            return $this->success('security_scan', $this->security->scan(
                $profile !== '' ? $profile : null,
                $this->option('include-targets') ? true : null
            ));
        } catch (\Throwable $e) {
            return $this->failed($this->security, $e);
        }
    }
}
