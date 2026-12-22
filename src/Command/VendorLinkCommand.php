<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\VendorAuditService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SpecCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:vendor-link', description: 'Record what was decided about vulnerable dependencies: the spec that fixes them, or a waiver with its reason')]
class VendorLinkCommand extends PartituraCommand
{
    public function __construct(
        private readonly VendorAuditService $audit,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('ids', InputArgument::REQUIRED, 'Comma-separated advisory ids of the last check, e.g. GHSA-wxmh-65f7-jcvw')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'The spec that fixes them')
            ->addOption('waive', null, InputOption::VALUE_NONE, 'Accept them as they are')
            ->addOption('reason', null, InputOption::VALUE_OPTIONAL, 'Why they are accepted (required with --waive)')
            ->addOption('clear', null, InputOption::VALUE_NONE, 'Forget the decision')
        ;
    }

    protected function handle(): int
    {
        $spec = is_string($this->option('spec')) && trim($this->option('spec')) !== '' ? trim($this->option('spec')) : null;
        $waive = (bool) $this->option('waive');
        $clear = (bool) $this->option('clear');

        if ((int) ($spec !== null) + (int) $waive + (int) $clear !== 1) {
            return $this->failure('E_INVALID_INPUT', 'Choose one: --spec=CODE, --waive --reason="…", or --clear.', $this->exitForCode('E_INVALID_INPUT'));
        }

        if ($spec !== null && !SpecCode::isValid($spec)) {
            return $this->failure('E_INVALID_INPUT', 'Invalid spec code: '.$spec, $this->exitForCode('E_INVALID_INPUT'));
        }

        try {
            $ids = $this->audit->decide(explode(',', (string) $this->argument('ids')), $spec, $waive ? (string) $this->option('reason') : null, $clear);
        } catch (\InvalidArgumentException $e) {
            return $this->failure('E_INVALID_INPUT', $e->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        return $this->success('vendor_link', [
            'ids' => $ids,
            'state' => $clear ? 'open' : ($spec !== null ? 'in_backlog' : 'waived'),
            'spec' => $spec !== null ? strtoupper($spec) : null,
            'reason' => $waive ? trim((string) $this->option('reason')) : null,
        ]);
    }
}
