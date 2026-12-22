<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseFlowService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-sync', description: 'Merge develop into the release branch')]
class ReleaseSyncCommand extends ReleaseBranchCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly ReleaseFlowService $flow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('semver', null, InputOption::VALUE_OPTIONAL, 'Release to update from develop; inferred when only one release is in progress')
        ;
    }

    protected function handle(): int
    {
        if (($blocked = $this->guardReleaseMode($this->config)) !== null) {
            return $blocked;
        }

        $version = $this->option('semver');

        try {
            $result = $this->flow->sync(is_string($version) && trim($version) !== '' ? $version : null);
        } catch (\InvalidArgumentException $exception) {
            return $this->invalidRelease($exception);
        }

        return $this->flowResult('release_sync', $result);
    }
}
