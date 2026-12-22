<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseFlowService;
use Partitura\Service\ReleaseService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-set', description: 'Update an existing release in the ledger')]
class ReleaseSetCommand extends PartituraCommand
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
            ->addOption('status', null, InputOption::VALUE_OPTIONAL, 'planned|in_progress|shipped')
            ->addOption('title', null, InputOption::VALUE_OPTIONAL, 'Short release name')
            ->addOption('branch', null, InputOption::VALUE_OPTIONAL, 'Git branch')
            ->addOption('specs', null, InputOption::VALUE_OPTIONAL, 'Comma-separated US-XXX codes (replaces list)')
            ->addOption('add-spec', null, InputOption::VALUE_OPTIONAL, 'Append one US-XXX (it leaves any other open version)')
            ->addOption('remove-spec', null, InputOption::VALUE_OPTIONAL, 'Drop one US-XXX from this version')
            ->addOption('shipped-at', null, InputOption::VALUE_OPTIONAL, 'ISO timestamp when status becomes shipped')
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

        if (trim($version) === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                '--semver is required.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $partial = [];

        foreach (['status', 'title', 'branch', 'shipped-at'] as $option) {
            $value = $this->option($option);

            if ($value === null || $value === false || $value === '') {
                continue;
            }

            $key = str_replace('-', '_', $option);
            $partial[$key] = $value;
        }

        $specs = $this->option('specs');

        if (is_string($specs) && trim($specs) !== '') {
            $partial['specs'] = array_values(array_filter(array_map(
                static fn (string $part): string => strtoupper(trim($part)),
                explode(',', $specs)
            ), static fn (string $part): bool => $part !== ''));
        }

        $addSpec = $this->option('add-spec');

        if (is_string($addSpec) && trim($addSpec) !== '') {
            $partial['add_spec'] = strtoupper(trim($addSpec));
        }

        $removeSpec = $this->option('remove-spec');

        if (is_string($removeSpec) && trim($removeSpec) !== '') {
            $partial['remove_spec'] = strtoupper(trim($removeSpec));
        }

        if ($partial === []) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide at least one of --status, --title, --branch, --specs, --add-spec, --remove-spec, or --shipped-at.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        try {
            $entry = $this->releases->set($version, $partial);
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $git = null;

        if (($entry['status'] ?? '') === 'in_progress') {
            try {
                $git = $this->flow->cut((string) $entry['version'], false);
            } catch (\InvalidArgumentException $exception) {
                $git = ['ok' => false, 'error' => $exception->getMessage()];
            }

            if (is_array($git['release'] ?? null)) {
                $entry = $git['release'];
            }
        }

        return $this->success('release', [
            'release' => $entry,
            'path' => $this->releases->path(),
            'git' => $git,
        ]);
    }
}
