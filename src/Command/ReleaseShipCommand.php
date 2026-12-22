<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseFlowService;
use Partitura\Service\ReleaseService;
use Partitura\Service\StoryBranchService;
use Partitura\Service\VersionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-ship', description: 'Merge the release branch into main, tag it, and back-merge into develop')]
class ReleaseShipCommand extends ReleaseBranchCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly ReleaseFlowService $flow,
        private readonly VersionService $versions,
        private readonly ReleaseService $releases,
        private readonly StoryBranchService $branches,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('semver', null, InputOption::VALUE_OPTIONAL, 'SemVer X.Y.Z')
            ->addOption('push', null, InputOption::VALUE_NONE, 'Push main, develop, and the version tag')
            ->addOption('defer-to', null, InputOption::VALUE_OPTIONAL, 'Move the stories still open to this version (x.y.z), or to the backlog (backlog), then ship')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Ship with stories still open; the release notes list them as not delivered')
            ->addOption('skill-hooks-done', null, InputOption::VALUE_OPTIONAL, 'Skill hooks of the before phase already run, comma-separated (settings.hooks)')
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

        // A version ships what it promised: its open stories are delivered,
        // moved to another version, or knowingly left behind.
        try {
            $open = $this->versions->openStories($version);
        } catch (\InvalidArgumentException $exception) {
            return $this->invalidRelease($exception);
        }

        $deferTo = trim((string) ($this->option('defer-to') ?? ''));
        $deferred = null;

        if ($open !== [] && $deferTo === '' && !$this->option('force')) {
            return $this->failure(
                'E_PRECONDITION',
                count($open).' '.(count($open) === 1 ? 'story' : 'stories').' of '.trim($version).' still open: '.implode(', ', array_column($open, 'code')).'.',
                $this->exitForCode('E_PRECONDITION'),
                'Deliver them, move them with --defer-to=x.y.z (or --defer-to=backlog), or ship anyway with --force.',
                ['open' => $open]
            );
        }

        $target = strtolower($deferTo) === 'backlog' ? null : $deferTo;

        if ($open !== [] && $target !== null) {
            try {
                $found = $this->releases->find($target);
            } catch (\InvalidArgumentException $exception) {
                return $this->invalidRelease($exception);
            }

            if ($found === null || ($found['status'] ?? '') === 'shipped' || $this->releases->normalizeVersion($target) === $this->releases->normalizeVersion($version)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "--defer-to={$deferTo} is not another open version.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Name a planned or in-progress version, or --defer-to=backlog.'
                );
            }
        }

        // What was approved is in the release branch: a done story still on its
        // own branch would ship as a promise, not as code.
        try {
            $release = $this->releases->find($version);
        } catch (\InvalidArgumentException $exception) {
            return $this->invalidRelease($exception);
        }

        $unlanded = $release !== null ? $this->branches->unlanded((string) $release['version'], $this->flow->releaseBranchName($release)) : [];

        if ($unlanded !== [] && !$this->option('force')) {
            return $this->failure(
                'E_PRECONDITION',
                'Done but not merged into the release branch: '.implode(', ', array_map(static fn (array $row): string => $row['spec'].' ('.$row['branch'].')', $unlanded)).'.',
                $this->exitForCode('E_PRECONDITION'),
                'Merge each with partitura:spec-branch US-XXX --land (or its pull request), then ship.',
                ['unlanded' => $unlanded]
            );
        }

        $hookContext = ['release' => trim($version), 'push' => (bool) $this->option('push')];

        if (($blocked = $this->beforeHooks('release.shipped', $hookContext)) !== null) {
            return $blocked;
        }

        try {
            $result = $this->flow->ship($version, (bool) $this->option('push'));
        } catch (\InvalidArgumentException $exception) {
            return $this->invalidRelease($exception);
        }

        // The ledger moves once the version is out, like its status: a
        // ship refused by git leaves the stories where they were.
        if (($result['ok'] ?? false) === true && $open !== [] && $deferTo !== '') {
            $this->releases->defer($version, array_column($open, 'code'), $target);
            $deferred = ['specs' => array_column($open, 'code'), 'to' => $target !== null ? ltrim($target, 'vV') : null];
        }

        if (($result['ok'] ?? false) === true) {
            $this->afterHooks('release.shipped', $hookContext);
        }

        $result['deferred'] = $deferred;
        $result['left_open'] = $deferTo === '' ? $open : [];

        return $this->flowResult('release_ship', $result);
    }
}
