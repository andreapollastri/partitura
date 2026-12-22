<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\GitService;
use Partitura\Service\ReleaseService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:release-import', description: 'Rebuild shipped releases from Git semver tags (vX.Y.Z or X.Y.Z)')]
class ReleaseImportCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly ReleaseService $releases,
        private readonly GitService $git,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview imports without writing')
            ->addOption('include-annotated', null, InputOption::VALUE_NONE, 'Include annotated tag messages as titles')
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

        if (!$this->git->isRepository()) {
            return $this->failure(
                'E_PRECONDITION',
                'Not a Git repository — cannot import tags.',
                $this->exitForCode('E_PRECONDITION')
            );
        }

        $tags = $this->git->semverTags((bool) $this->option('include-annotated'));

        if ($tags === []) {
            return $this->success('release_import', [
                'imported' => [],
                'skipped' => [],
                'count' => 0,
                'dry_run' => (bool) $this->option('dry-run'),
                'hint' => 'No semver tags found. Expected vX.Y.Z or X.Y.Z.',
            ]);
        }

        try {
            $result = $this->releases->importFromTags($tags, (bool) $this->option('dry-run'));
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        return $this->success('release_import', [
            'imported' => $result['imported'],
            'skipped' => $result['skipped'],
            'count' => count($result['imported']),
            'dry_run' => (bool) $this->option('dry-run'),
            'path' => $this->releases->path(),
        ]);
    }
}
