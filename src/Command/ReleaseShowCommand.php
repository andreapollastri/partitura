<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\VersionService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-show', description: 'One version: its stories, progress, forecast against its milestone, and release notes')]
class ReleaseShowCommand extends PartituraCommand
{
    public function __construct(
        private readonly VersionService $versions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('semver', null, InputOption::VALUE_OPTIONAL, 'SemVer X.Y.Z; the version the work is on when omitted')
        ;
    }

    protected function handle(): int
    {
        if (!$this->versions->enabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'No version to show: release mode is off and the ledger is empty.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --release-mode=YES'
            );
        }

        $version = trim((string) ($this->option('semver') ?? ''));

        if ($version === '') {
            $version = (string) ($this->versions->current()['version'] ?? '');

            if ($version === '') {
                return $this->failure(
                    'E_PRECONDITION',
                    'No open version: every version is shipped.',
                    $this->exitForCode('E_PRECONDITION'),
                    'Name one with --semver=, or register the next with partitura:release-add.'
                );
            }
        }

        try {
            $found = $this->versions->show($version);
        } catch (\InvalidArgumentException $exception) {
            return $this->failure('E_INVALID_INPUT', $exception->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        if ($found === null) {
            return $this->failure(
                'E_NOT_FOUND',
                "Release {$version} not found.",
                $this->exitForCode('E_NOT_FOUND'),
                'List the versions with: php bin/console partitura:release-list'
            );
        }

        unset($found['notes']);

        return $this->success('release_show', $found + [
            'open' => $this->versions->openStories($found['version']),
            'unassigned' => $this->versions->unassigned(),
        ]);
    }
}
