<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseFlowService;
use Partitura\Service\ReleaseService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-add', description: 'Register a new release in the ledger')]
class ReleaseAddCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly ReleaseService $releases,
        private readonly ReleaseFlowService $flow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('semver', null, InputOption::VALUE_OPTIONAL, 'SemVer X.Y.Z')
            ->addOption('title', null, InputOption::VALUE_OPTIONAL, 'Short release name')
            ->addOption('status', null, InputOption::VALUE_OPTIONAL, 'planned|in_progress|shipped', 'planned')
            ->addOption('branch', null, InputOption::VALUE_OPTIONAL, 'Git branch (default release/x.y.z)')
            ->addOption('specs', null, InputOption::VALUE_OPTIONAL, 'Comma-separated US-XXX codes')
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

        $version = (string) ($this->option('semver') ?? '');
        $title = (string) ($this->option('title') ?? '');

        if (trim($version) === '' || trim($title) === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Both --semver and --title are required.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $specs = $this->parseSpecs((string) ($this->option('specs') ?? ''));
        $branch = $this->option('branch');
        $branch = is_string($branch) && trim($branch) !== '' ? trim($branch) : null;

        try {
            $entry = $this->releases->add(
                $version,
                $title,
                (string) ($this->option('status') ?? 'planned'),
                $specs,
                $branch
            );
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $git = $this->openBranch($this->flow, $entry);

        return $this->success('release', [
            'release' => is_array($git) && is_array($git['release'] ?? null) ? $git['release'] : $entry,
            'path' => $this->releases->path(),
            'git' => $git,
        ]);
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>|null
     */
    protected function openBranch(ReleaseFlowService $flow, array $entry): ?array
    {
        if (($entry['status'] ?? '') !== 'in_progress') {
            return null;
        }

        try {
            return $flow->cut((string) $entry['version'], false);
        } catch (\InvalidArgumentException $exception) {
            return ['ok' => false, 'error' => $exception->getMessage()];
        }
    }

    /**
     * @return list<string>
     */
    protected function parseSpecs(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $part): string => strtoupper(trim($part)),
            explode(',', $raw)
        ), static fn (string $part): bool => $part !== ''));
    }
}
