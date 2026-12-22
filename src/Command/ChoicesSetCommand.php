<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ChoicesService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Yaml\Yaml;

#[AsCommand(name: 'partitura:choices-set', description: 'Persist inception/settings choices for the Partitura dashboard')]
class ChoicesSetCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly ChoicesService $choices,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('from-prd', null, InputOption::VALUE_NONE, 'Scrape key fields from the PRD into choices.yaml')
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'YAML file of choices to merge')
            ->addOption('project-kind', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('website-type', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('package-origin', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('package-path', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('package-git', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('delivery-target', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('business-model', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('prior-art', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('success-signal', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('kill-condition', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('budget-sensitivity', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('frontend-topology', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('data-store', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('hierarchy', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('search', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('cli-tooling', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('deadlines', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('admin-panel', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('local-dev', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('deploy-platform', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('server-management', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('ops-owner', null, InputOption::VALUE_OPTIONAL, '')
            ->addOption('support-window', null, InputOption::VALUE_OPTIONAL, '')
        ;
    }

    protected function handle(): int
    {
        if ((bool) $this->option('from-prd')) {
            $payload = $this->choices->syncFromPrd();

            return $this->success('choices', [
                'choices' => $payload,
                'path' => $this->choices->path(),
            ]);
        }

        $merge = [];

        if ($file = $this->option('file')) {
            if (!is_file((string) $file)) {
                return $this->failure(
                    'E_NOT_FOUND',
                    "Choices file not found: {$file}",
                    $this->exitForCode('E_NOT_FOUND')
                );
            }

            $parsed = Yaml::parseFile((string) $file);

            if (!is_array($parsed)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    'Choices file must contain a YAML mapping.',
                    $this->exitForCode('E_INVALID_INPUT')
                );
            }

            $merge = $parsed;
        }

        $map = [
            'project_kind' => 'project-kind',
            'website_type' => 'website-type',
            'package_origin' => 'package-origin',
            'package_path' => 'package-path',
            'package_git' => 'package-git',
            'delivery_target' => 'delivery-target',
            'business_model' => 'business-model',
            'prior_art' => 'prior-art',
            'success_signal' => 'success-signal',
            'kill_condition' => 'kill-condition',
            'budget_sensitivity' => 'budget-sensitivity',
            'frontend_topology' => 'frontend-topology',
            'data_store' => 'data-store',
            'hierarchy_pattern' => 'hierarchy',
            'search' => 'search',
            'cli_tooling' => 'cli-tooling',
            'deadlines' => 'deadlines',
            'admin_panel' => 'admin-panel',
            'local_dev' => 'local-dev',
            'deploy_platform' => 'deploy-platform',
            'server_management' => 'server-management',
            'ops_owner' => 'ops-owner',
            'support_window' => 'support-window',
        ];

        foreach ($map as $key => $option) {
            $value = $this->option($option);

            if (is_string($value) && trim($value) !== '') {
                $merge[$key] = trim($value);
            }
        }

        if ($merge === []) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide --from-prd, --file=, or at least one choice flag.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $payload = $this->choices->write($merge);

        return $this->success('choices', [
            'choices' => $payload,
            'path' => $this->choices->path(),
        ]);
    }
}
