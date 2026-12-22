<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\FrontendService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:frontend-scan', description: 'Scan the external frontend repository: workspace and projects, agent rules, observed conventions, commands, API client')]
class FrontendScanCommand extends PartituraCommand
{
    public function __construct(
        private readonly FrontendService $frontend,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('path', null, InputOption::VALUE_OPTIONAL, 'Scan this absolute path instead of the configured frontend repo')
            ->addOption('project', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Target project (repeat, or comma-separated) instead of the configured ones')
            ->addOption('full', null, InputOption::VALUE_NONE, 'List every project of the workspace with its targets and dependencies')
            ->addOption('no-cli', null, InputOption::VALUE_NONE, 'Do not run the nx installed in the workspace; read the files only')
            ->addOption('fresh', null, InputOption::VALUE_NONE, 'Rebuild the cached Nx graph')
        ;
    }

    protected function handle(): int
    {
        $path = $this->option('path');
        $scanPath = is_string($path) && trim($path) !== '' ? trim($path) : null;

        if ($scanPath !== null) {
            $validation = $this->frontend->validatePath($scanPath);

            if (!$validation['valid']) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    'Invalid frontend repo path.',
                    $this->exitForCode('E_INVALID_INPUT'),
                    implode(' ', $validation['errors'])
                );
            }
        }

        $projects = $this->projects();

        $scan = $this->frontend->scan(
            $scanPath,
            $projects === [] ? null : $projects,
            !(bool) $this->option('no-cli'),
            (bool) $this->option('fresh'),
            (bool) $this->option('full'),
        );

        if (($scan['ok'] ?? false) !== true) {
            return $this->failure(
                'E_PRECONDITION',
                (string) ($scan['error'] ?? 'Frontend scan failed.'),
                $this->exitForCode('E_PRECONDITION'),
                is_array($scan['errors'] ?? null) ? implode(' ', $scan['errors']) : null
            );
        }

        return $this->success('frontend-scan', $scan);
    }

    /**
     * @return list<string>
     */
    protected function projects(): array
    {
        $projects = [];

        foreach ((array) $this->option('project') as $value) {
            foreach (explode(',', (string) $value) as $name) {
                if (trim($name) !== '') {
                    $projects[] = trim($name);
                }
            }
        }

        return array_values(array_unique($projects));
    }
}
