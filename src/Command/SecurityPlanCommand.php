<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:security-plan', description: 'Group confirmed security findings by kind and fix, so each group becomes one triage handoff (a leaked secret never merges)')]
class SecurityPlanCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('ids', null, InputOption::VALUE_OPTIONAL, 'The confirmed findings, separated by commas')
        ;
    }

    protected function handle(): int
    {
        if (($off = $this->scannerOff($this->security)) !== null) {
            return $off;
        }

        try {
            return $this->success('security_plan', $this->security->plan([(string) $this->option('ids')]));
        } catch (\Throwable $e) {
            return $this->failed($this->security, $e);
        }
    }
}
