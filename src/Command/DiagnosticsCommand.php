<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\DiagnosticsService;
use Partitura\Support\App;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:diagnostics', description: 'Collect a read-only runtime diagnostics snapshot (status, health checks, redacted log tail)')]
class DiagnosticsCommand extends PartituraCommand
{
    public function __construct(
        private readonly DiagnosticsService $diagnostics,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('lines', null, InputOption::VALUE_OPTIONAL, 'Number of log lines to return (default from config)')
            ->addOption('no-logs', null, InputOption::VALUE_NONE, 'Skip log tail; return status and checks only')
        ;
    }

    protected function handle(): int
    {
        if (!(bool) App::option('diagnostics.enabled', true)) {
            return $this->failure(
                'E_PRECONDITION',
                'Diagnostics are disabled.',
                $this->exitForCode('E_PRECONDITION'),
                'Set PARTITURA_DIAGNOSTICS_ENABLED=true to enable them.'
            );
        }

        $linesOption = $this->option('lines');
        $lines = is_numeric($linesOption) ? (int) $linesOption : null;
        $includeLogs = !(bool) $this->option('no-logs');

        return $this->success('diagnostics', $this->diagnostics->snapshot($lines, $includeLogs));
    }
}
