<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\VersionService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-notes', description: 'Release notes of a version: drafted from its stories, or kept as the team wrote them')]
class ReleaseNotesCommand extends PartituraCommand
{
    public function __construct(
        private readonly VersionService $versions,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('semver', null, InputOption::VALUE_OPTIONAL, 'SemVer X.Y.Z; the version the work is on when omitted')
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Markdown to keep as the notes (the draft rewritten in the words of the product)')
            ->addOption('write', null, InputOption::VALUE_NONE, 'Keep the notes in paths.release_notes (vX.Y.Z.md)')
        ;
    }

    protected function handle(): int
    {
        if (!$this->versions->enabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'No version to write notes for: release mode is off and the ledger is empty.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --release-mode=YES'
            );
        }

        $version = trim((string) ($this->option('semver') ?? ''));
        $version = $version !== '' ? $version : (string) ($this->versions->current()['version'] ?? '');

        try {
            $found = $version !== '' ? $this->versions->show($version) : null;
        } catch (\InvalidArgumentException $exception) {
            return $this->failure('E_INVALID_INPUT', $exception->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        if ($found === null) {
            return $this->failure(
                'E_NOT_FOUND',
                $version !== '' ? "Release {$version} not found." : 'No open version: name one with --semver=.',
                $this->exitForCode('E_NOT_FOUND')
            );
        }

        $file = $this->option('file');
        $markdown = $found['notes'];

        if (is_string($file) && $file !== '') {
            $path = $this->config->absolutePath($file);

            if (!is_file($path)) {
                return $this->failure('E_NOT_FOUND', "File not found: {$file}", $this->exitForCode('E_NOT_FOUND'));
            }

            $markdown = (string) file_get_contents($path);
        }

        $written = null;

        if ($this->option('write') || (is_string($file) && $file !== '')) {
            $written = $this->versions->writeNotes($found['version'], $markdown);
        } elseif ($found['notes_written']) {
            // Kept notes are the team's words: they win over the draft.
            $markdown = (string) file_get_contents($found['notes_path']);
        }

        return $this->success('release_notes', [
            'version' => $found['version'],
            'status' => $found['status'],
            'markdown' => $markdown,
            'draft' => $found['notes'],
            'path' => $found['notes_path'],
            'kept' => $written !== null || $found['notes_written'],
            'written' => $written !== null,
            'open' => $this->versions->openStories($found['version']),
        ]);
    }
}
