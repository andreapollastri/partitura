<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\Tracker\TrackerException;
use Partitura\Service\TrackerService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:tracker-pull', description: 'Read the project tracker and report drift against the backlog; --apply writes statuses back')]
class TrackerPullCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly TrackerService $tracker,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('spec', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only check these spec codes (repeatable); default is every linked spec')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Write the mapped remote status back into the backlog (DONE is never applied)')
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
            $report = $this->tracker->pull([
                'codes' => $this->specCodes(),
                'apply' => (bool) $this->option('apply'),
            ]);
        } catch (TrackerException $exception) {
            return $this->failure(
                'E_CONNECTOR',
                $exception->getMessage(),
                $this->exitForCode('E_CONNECTOR'),
                'Run php bin/console partitura:tracker-status --ping to check credentials and the target board.'
            );
        }

        if ($report['errors'] !== []) {
            return $this->failure(
                'E_CONNECTOR',
                count($report['errors']).' linked stories could not be read.',
                $this->exitForCode('E_CONNECTOR'),
                'See details for the per-spec provider errors.',
                $report
            );
        }

        return $this->success('tracker-pull', $report + [
            'hint' => $this->hint($report),
        ]);
    }

    /**
     * @param array<string, mixed> $report
     */
    protected function hint(array $report): ?string
    {
        $summary = is_array($report['summary'] ?? null) ? $report['summary'] : [];
        $drifted = (int) ($summary['drifted'] ?? 0);

        if ($drifted === 0) {
            return null;
        }

        if ((bool) ($report['apply'] ?? false)) {
            return 'Statuses that map to DONE were left alone — approve them through /mate-partitura-review.';
        }

        return $drifted.' stories drifted. Re-run with --apply to write the mapped statuses into the backlog.';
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
