<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\Frontend\WorkspaceLocator;
use Partitura\Service\FrontendService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:frontend-set', description: 'Link the external frontend repository: path (.env.local), stack, target projects, and mode (.partitura/config.yaml)')]
class FrontendSetCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly FrontendService $frontend,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('path', null, InputOption::VALUE_OPTIONAL, 'Absolute path to the external frontend repository')
            ->addOption('workspace', null, InputOption::VALUE_OPTIONAL, 'Absolute path to the workspace (monorepo) the repository builds in, when it is neither the repository nor one of its parent folders')
            ->addOption('clear-workspace', null, InputOption::VALUE_NONE, 'Forget the workspace path')
            ->addOption('stack', null, InputOption::VALUE_OPTIONAL, 'Frontend stack label (React, Vue, Angular, Svelte, Next.js, …)')
            ->addOption('project', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Workspace project of this product in a monorepo (repeat, or comma-separated); replaces the list')
            ->addOption('clear-projects', null, InputOption::VALUE_NONE, 'Forget the target projects')
            ->addOption('mode', null, InputOption::VALUE_OPTIONAL, 'driven (Partitura writes the frontend) or handoff (the frontend team builds from a brief)')
            ->addOption('skip-check', null, InputOption::VALUE_NONE, 'Keep project names the files of the workspace do not show')
        ;
    }

    protected function handle(): int
    {
        $path = $this->option('path');
        $stack = $this->option('stack');
        $mode = $this->option('mode');
        $projects = $this->projects();
        $clearProjects = (bool) $this->option('clear-projects');

        $workspace = $this->option('workspace');
        $hasWorkspace = is_string($workspace) && trim($workspace) !== '';
        $clearWorkspace = (bool) $this->option('clear-workspace');
        $hasPath = is_string($path) && trim($path) !== '';
        $hasStack = is_string($stack) && trim($stack) !== '';
        $hasMode = is_string($mode) && trim($mode) !== '';

        if (!$hasPath && !$hasStack && !$hasMode && !$hasWorkspace && !$clearWorkspace && $projects === [] && !$clearProjects) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide at least one of --path, --workspace, --stack, --project, --clear-projects, --clear-workspace, or --mode.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        if ($hasMode && !in_array(strtolower(trim((string) $mode)), FrontendService::MODES, true)) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Unknown mode: '.trim((string) $mode).'.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Modes: driven (this workspace writes the frontend), handoff (the frontend team builds from partitura:frontend-brief).'
            );
        }

        $partial = [];
        $root = $this->config->frontendRepoPath();

        if ($hasPath) {
            $validation = $this->frontend->validatePath(trim((string) $path));

            if (!$validation['valid']) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    'Invalid frontend repo path.',
                    $this->exitForCode('E_INVALID_INPUT'),
                    implode(' ', $validation['errors'])
                );
            }

            $partial['repo_path'] = $validation['path'];
            $root = $validation['path'];
        }

        $workspacePath = $this->config->frontendWorkspacePath();

        if ($hasWorkspace) {
            $validation = $this->frontend->validatePath(trim((string) $workspace));

            if (!$validation['valid'] || !WorkspaceLocator::isWorkspace($validation['path'], false)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    'Invalid frontend workspace path.',
                    $this->exitForCode('E_INVALID_INPUT'),
                    $validation['valid'] ? 'The folder holds no workspace: no nx.json, angular.json, pnpm-workspace.yaml, rush.json, lerna.json, or package.json workspaces.' : implode(' ', $validation['errors'])
                );
            }

            $partial['workspace_path'] = $validation['path'];
            $workspacePath = $validation['path'];
        } elseif ($clearWorkspace) {
            $partial['workspace_path'] = null;
            $workspacePath = null;
        }

        $workspaceKind = null;

        if ($projects !== []) {
            if (!is_string($root) || !is_dir($root)) {
                return $this->failure(
                    'E_PRECONDITION',
                    'Link the frontend repository before naming its projects.',
                    $this->exitForCode('E_PRECONDITION'),
                    'Run partitura:frontend-set --path=/absolute/path --project=<name>.'
                );
            }

            $known = $this->frontend->projectsOf($root, $workspacePath);
            $workspaceKind = $known['kind'];
            $resolved = [];
            $unknown = [];

            foreach ($projects as $given) {
                $name = FrontendService::matchProject($given, $known['projects']);

                if ($name !== null) {
                    $resolved[] = $name;
                } elseif ($this->option('skip-check')) {
                    $resolved[] = $given;
                } else {
                    $unknown[] = $given;
                }
            }

            if ($unknown !== []) {
                $applications = array_keys(array_filter($known['projects'], static fn (array $project): bool => $project['type'] === 'application'));

                return $this->failure(
                    'E_INVALID_INPUT',
                    'Unknown project: '.implode(', ', $unknown).'.',
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Applications in this '.$known['kind'].' workspace: '.(implode(', ', array_slice($applications, 0, 30)) ?: 'none').'. A project inferred only by an Nx plugin can be kept with --skip-check.',
                    ['projects' => array_slice(array_keys($known['projects']), 0, 100)]
                );
            }

            $partial['projects'] = array_values(array_unique($resolved));
        } elseif ($clearProjects) {
            $partial['projects'] = [];
        }

        if ($hasStack) {
            $partial['stack'] = trim((string) $stack);
        }

        if ($hasMode) {
            $partial['mode'] = strtolower(trim((string) $mode));
        }

        $saved = $this->config->updateFrontend($partial);

        return $this->success('frontend-set', [
            'frontend' => $saved,
            'updated' => array_keys($partial),
            'workspace' => $workspaceKind,
            'config_path' => $this->config->configPath(),
            'env_key' => array_key_exists('repo_path', $partial) ? 'PARTITURA_FRONTEND_REPO_PATH' : (array_key_exists('workspace_path', $partial) ? 'PARTITURA_FRONTEND_WORKSPACE_PATH' : null),
            'hint' => array_key_exists('repo_path', $partial)
                ? 'Frontend repo path is stored in PARTITURA_FRONTEND_REPO_PATH (.env.local), not in config.yaml. Run partitura:frontend-scan next.'
                : null,
        ]);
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
