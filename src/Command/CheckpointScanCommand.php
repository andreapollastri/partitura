<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CheckpointService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:checkpoint-scan', description: 'Run the static security scan (the taint analysis of Psalm and a few checks of the configuration) and keep the result for the Security page of the dashboard')]
class CheckpointScanCommand extends PartituraCommand
{
    public function __construct(
        private readonly CheckpointService $checkpoint,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('only', null, InputOption::VALUE_OPTIONAL, 'Comma-separated check names to run')
            ->addOption('skip', null, InputOption::VALUE_OPTIONAL, 'Comma-separated check names to skip')
            ->addOption('cached', null, InputOption::VALUE_NONE, 'Answer the last scan instead of running it again')
            ->addOption('report', null, InputOption::VALUE_NONE, 'Write the result to {paths.security}/checkpoint.md')
            ->addOption('fail-on-warn', null, InputOption::VALUE_NONE, 'With --gate, a warning fails too')
            ->addOption('gate', null, InputOption::VALUE_NONE, 'Exit 1 when a check fails')
        ;
    }

    protected function handle(): int
    {
        if ($this->option('cached')) {
            $summary = $this->checkpoint->latest();

            if ($summary === null) {
                return $this->failure('E_NOT_FOUND', 'No security scan was kept yet.', $this->exitForCode('E_NOT_FOUND'), 'Run: php bin/console partitura:checkpoint-scan');
            }
        } else {
            try {
                $only = $this->names('only');
                $skip = $this->names('skip');

                if ($this->checkpoint->needsPsalm($only, $skip) && ($missing = $this->checkpoint->missing()) !== []) {
                    return $this->failure(
                        'E_PRECONDITION',
                        'The scan needs '.implode(' and ', $missing).', not installed in this project.',
                        $this->exitForCode('E_PRECONDITION'),
                        implode(' && ', CheckpointService::INSTALL)
                    );
                }

                $summary = $this->checkpoint->scan($only, $skip);
            } catch (\InvalidArgumentException $e) {
                return $this->failure('E_INVALID_INPUT', $e->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
            } catch (\RuntimeException $e) {
                return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'));
            }
        }

        $summary['report'] = $this->option('report') ? $this->checkpoint->writeReport($summary)['relative'] : null;
        unset($summary['history']);

        $this->success('checkpoint_scan', $summary);

        $fails = $summary['verdict'] === 'FAIL' || ($this->option('fail-on-warn') && $summary['verdict'] === 'WARN');

        return $this->option('gate') && $fails ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    protected function names(string $option): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->option($option)))));
    }
}
