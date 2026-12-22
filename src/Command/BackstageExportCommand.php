<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\BackstageService;
use Partitura\Service\ConfigService;
use Partitura\Support\AtomicFile;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:backstage-export', description: 'Export Backstage catalog entities, TechDocs sources, and a delivery snapshot from .partitura/')]
class BackstageExportCommand extends PartituraCommand
{
    public function __construct(
        private readonly BackstageService $backstage,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('write', null, InputOption::VALUE_NONE, 'Write the catalog descriptor, MkDocs config, and TechDocs sources into the project')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite an existing catalog-info.yaml / mkdocs.yml')
            ->addOption('catalog', null, InputOption::VALUE_OPTIONAL, 'Path for the Backstage catalog descriptor (default: catalog-info.yaml)')
            ->addOption('mkdocs', null, InputOption::VALUE_OPTIONAL, 'Path for the MkDocs/TechDocs config (default: mkdocs.yml)')
            ->addOption('no-techdocs', null, InputOption::VALUE_NONE, 'Skip TechDocs generation — catalog descriptor only')
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Write the JSON bundle to this path instead of returning it in the envelope')
            ->addOption('api-base', null, InputOption::VALUE_OPTIONAL, 'Absolute Partitura API base URL for entity links (e.g. https://app.test/partitura/api)')
        ;
    }

    protected function handle(): int
    {
        if (!$this->backstage->enabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'The Backstage integration is disabled.',
                $this->exitForCode('E_PRECONDITION'),
                'Set partitura.backstage.enabled (PARTITURA_BACKSTAGE_ENABLED) to true.'
            );
        }

        $apiBase = $this->stringOption('api-base');

        if ((bool) $this->option('write')) {
            if (!$this->config->hasProjectConfig()) {
                return $this->failure(
                    'E_PRECONDITION',
                    'Partitura is not installed in this project.',
                    $this->exitForCode('E_PRECONDITION'),
                    'Run php bin/console partitura:install first.'
                );
            }

            $report = $this->backstage->write([
                'force' => (bool) $this->option('force'),
                'techdocs' => !(bool) $this->option('no-techdocs'),
                'api_base' => $apiBase,
                'catalog' => $this->stringOption('catalog'),
                'mkdocs' => $this->stringOption('mkdocs'),
            ]);

            return $this->success('backstage-export', $report + [
                'hint' => $this->skippedHint($report),
            ]);
        }

        $bundle = $this->backstage->bundle($apiBase);
        $file = $this->stringOption('file');

        if ($file !== null) {
            $json = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($json === false) {
                return $this->failure('E_INTERNAL', 'Failed to encode the Backstage bundle as JSON.', $this->exitForCode('E_INTERNAL'));
            }

            AtomicFile::write($file, $json.PHP_EOL);

            return $this->success('backstage-export', [
                'path' => $file,
                'generated_at' => $bundle['generated_at'],
                'entity_refs' => $bundle['catalog']['entity_refs'],
            ]);
        }

        return $this->success('backstage-export', $bundle);
    }

    /**
     * @param array<string, mixed> $report
     */
    protected function skippedHint(array $report): ?string
    {
        $skipped = [];

        foreach (['catalog', 'mkdocs'] as $key) {
            $entry = $report[$key] ?? null;

            if (is_array($entry) && ($entry['skipped'] ?? false) === true) {
                $skipped[] = (string) $entry['path'];
            }
        }

        return $skipped === []
            ? null
            : 'Kept existing '.implode(' and ', $skipped).'. Re-run with --force to overwrite.';
    }

    protected function stringOption(string $key): ?string
    {
        $value = $this->option($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
