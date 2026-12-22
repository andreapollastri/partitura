<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\SbomService;
use Partitura\Service\VendorAuditService;
use Partitura\Support\AtomicFile;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:sbom', description: 'The software bill of materials — Composer and JavaScript dependencies, the frontend companion included — from the lockfiles')]
class SbomCommand extends PartituraCommand
{
    public function __construct(
        private readonly SbomService $sbom,
        private readonly VendorAuditService $audit,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('full', null, InputOption::VALUE_NONE, 'List every component, not only the summary')
            ->addOption('write', null, InputOption::VALUE_OPTIONAL, 'Write the SBOM under {paths.security')
        ;
    }

    protected function handle(): int
    {
        $write = $this->option('write');

        if ($write !== null && !in_array($write, ['md', 'cyclonedx', 'both'], true)) {
            return $this->failure('E_INVALID_INPUT', '--write takes md, cyclonedx, or both.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $inventory = $this->sbom->inventory();
        $latest = $this->audit->latest();
        $written = [];

        if ($write !== null) {
            $directory = rtrim((string) $this->config->setupInfo()['paths']['security'], '/');

            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            if ($write === 'md' || $write === 'both') {
                AtomicFile::write($directory.'/sbom.md', $this->sbom->markdown($latest));
                $written[] = $this->config->relativePath($directory.'/sbom.md');
            }

            if ($write === 'cyclonedx' || $write === 'both') {
                AtomicFile::write($directory.'/sbom.cdx.json', (string) json_encode($this->sbom->cyclonedx($latest), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                $written[] = $this->config->relativePath($directory.'/sbom.cdx.json');
            }
        }

        $data = [
            'project' => $inventory['project'],
            'inventories' => $inventory['inventories'],
            'totals' => $inventory['totals'],
            'licenses' => [
                'classes' => $inventory['licenses']['classes'],
                'top' => array_slice($inventory['licenses']['licenses'], 0, 10),
                'copyleft' => $inventory['licenses']['copyleft'],
            ],
            'abandoned' => array_values(array_map(
                static fn (array $component): array => ['name' => $component['name'], 'version' => $component['version'], 'replacement' => is_string($component['abandoned']) ? $component['abandoned'] : null],
                array_filter($inventory['components'], static fn (array $component): bool => $component['abandoned'] !== false)
            )),
            'vulnerabilities' => $latest === null ? null : [
                'checked_at' => $latest['checked_at'],
                'stale' => $latest['stale'],
                'counts' => $latest['counts'],
            ],
            'written' => $written,
        ];

        if ($this->option('full')) {
            $data['components'] = $inventory['components'];
        }

        return $this->success('sbom', $data);
    }
}
