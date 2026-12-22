<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseFlowService;
use Partitura\Service\StoryBranchService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-feature', description: 'Create the feature branch for a spec from its release branch')]
class ReleaseFeatureCommand extends ReleaseBranchCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly ReleaseFlowService $flow,
        private readonly StoryBranchService $branches,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('semver', null, InputOption::VALUE_OPTIONAL, 'Release to branch from; inferred when only one release is in progress')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'US-XXX')
            ->addOption('slug', null, InputOption::VALUE_OPTIONAL, 'Short branch suffix')
            ->addOption('no-checkout', null, InputOption::VALUE_NONE, 'Create the branch without switching to it')
            ->addOption('push', null, InputOption::VALUE_NONE, 'Push the release branch and the feature branch')
        ;
    }

    protected function handle(): int
    {
        if (($blocked = $this->guardReleaseMode($this->config)) !== null) {
            return $blocked;
        }

        $spec = (string) ($this->option('spec') ?? '');

        if (trim($spec) === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                '--spec is required.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $version = $this->option('semver');
        $slug = $this->option('slug');

        try {
            $result = $this->flow->feature(
                is_string($version) && trim($version) !== '' ? $version : null,
                $spec,
                is_string($slug) && trim($slug) !== '' ? $slug : null,
                !(bool) $this->option('no-checkout'),
                (bool) $this->option('push')
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->invalidRelease($exception);
        }

        // The stories it is blocked by come along while they wait for review.
        if (($result['ok'] ?? false) === true && ($result['skipped'] ?? false) !== true && ($result['checked_out'] ?? false) === true) {
            $stack = $this->branches->prepare($spec);

            if (($stack['ok'] ?? false) !== true) {
                $result['ok'] = false;
                $result['error'] = (string) ($stack['error'] ?? 'Could not merge the branches of the blockers.');
            }

            $result['stacked'] = $stack['stacked'] ?? [];
            $result['waiting'] = $stack['waiting'] ?? [];
        }

        return $this->flowResult('release_feature', $result);
    }
}
