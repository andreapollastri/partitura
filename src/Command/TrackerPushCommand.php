<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\Tracker\TrackerException;
use Partitura\Service\TrackerService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:tracker-push', description: 'Push the backlog (and plan tasks as native subtasks) into the configured project tracker')]
class TrackerPushCommand extends PartituraCommand
{
    public function __construct(
        private readonly TrackerService $tracker,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('spec', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only push these spec codes (repeatable); default is the whole backlog')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would change without calling the provider')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Push every selected spec even when nothing changed since the last push')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->hasProjectConfig()) {
            return $this->failure(
                'E_PRECONDITION',
                'Partitura is not installed in this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Run php bin/console partitura:install first.'
            );
        }

        try {
            $report = $this->tracker->push([
                'codes' => $this->specCodes(),
                'dry_run' => (bool) $this->option('dry-run'),
                'force' => (bool) $this->option('force'),
            ]);
        } catch (TrackerException $exception) {
            return $this->failure(
                'E_CONNECTOR',
                $exception->getMessage(),
                $this->exitForCode('E_CONNECTOR'),
                'Run php bin/console partitura:tracker-status --ping to check credentials and the target board.'
            );
        }

        // Per-spec failures do not abort the run, but they must not read as
        // success either — the envelope carries both.
        if ($report['errors'] !== []) {
            // `stories` holds the successes only, so the attempted total is
            // both lists together.
            return $this->failure(
                'E_CONNECTOR',
                count($report['errors']).' of '.(count($report['stories']) + count($report['errors']))
                    .' stories failed to sync.',
                $this->exitForCode('E_CONNECTOR'),
                'See details for the per-spec provider errors.',
                $report
            );
        }

        return $this->success('tracker-push', $report);
    }

    /**
     * @return list<string>
     */
    protected function specCodes(): array
    {
        $codes = $this->option('spec');

        if (!is_array($codes)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $code): string => trim((string) $code),
            $codes
        ), fn (string $code): bool => $code !== ''));
    }
}
