<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseFlowService;
use Partitura\Service\ReleaseService;
use Partitura\Service\VersionService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-list', description: 'List releases from the ledger (.partitura/releases.yaml)')]
class ReleaseListCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly ReleaseService $releases,
        private readonly ReleaseFlowService $flow,
        private readonly VersionService $versions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('status', null, InputOption::VALUE_OPTIONAL, 'Filter by planned|in_progress|shipped')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->releaseModeEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Release mode is disabled (settings.release_mode = NO).',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --release-mode=YES'
            );
        }

        $status = $this->option('status');

        if (is_string($status) && trim($status) !== '') {
            $normalized = strtolower(trim(str_replace('-', '_', (string) $status)));

            if (!in_array($normalized, ReleaseService::STATUSES, true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --status value: {$status}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', ReleaseService::STATUSES).'.'
                );
            }
        }

        $items = $this->releases->list(is_string($status) && trim($status) !== '' ? (string) $status : null);
        $progress = [];

        foreach ($this->versions->rows() as $row) {
            $progress[$row['version']] = [
                'specs' => $row['counts'],
                'points' => $row['points'],
                'progress' => $row['progress'],
                'forecast_end' => $row['forecast_end'],
                'milestone' => $row['milestone'],
                'risk' => $row['risk'],
            ];
        }

        // Each release with what it has delivered, from the backlog: the
        // ledger names the stories, the backlog says where they stand.
        $items = array_map(
            static fn (array $release): array => $release + ['progress' => $progress[(string) ($release['version'] ?? '')] ?? null],
            $items
        );
        $current = $this->versions->current();

        return $this->success('release_list', [
            'releases' => $items,
            'count' => count($items),
            'path' => $this->releases->path(),
            'open_count' => count($this->releases->openReleases()),
            'current' => $current,
            'unassigned' => $this->versions->unassigned(),
            'git' => $this->flow->context(),
        ]);
    }
}
