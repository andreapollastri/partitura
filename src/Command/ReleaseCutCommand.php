<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseFlowService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-cut', description: 'Open the Gitflow release branch and mark the release in progress')]
class ReleaseCutCommand extends ReleaseBranchCommand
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
            ->addOption('semver', null, InputOption::VALUE_OPTIONAL, 'SemVer X.Y.Z')
            ->addOption('no-checkout', null, InputOption::VALUE_NONE, 'Create the branch without switching to it')
            ->addOption('push', null, InputOption::VALUE_NONE, 'Push the release branch to origin')
        ;
    }

    protected function handle(): int
    {
        if (($blocked = $this->guardReleaseMode($this->config)) !== null) {
            return $blocked;
        }

        $version = (string) ($this->option('semver') ?? '');

        if (trim($version) === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                '--semver is required.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        try {
            $result = $this->flow->cut($version, !(bool) $this->option('no-checkout'), (bool) $this->option('push'));
        } catch (\InvalidArgumentException $exception) {
            return $this->invalidRelease($exception);
        }

        return $this->flowResult('release_cut', $result);
    }
}
