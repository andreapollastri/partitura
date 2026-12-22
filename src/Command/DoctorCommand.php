<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CodeQualityService;
use Partitura\Service\ConfigService;
use Partitura\Service\HookService;
use Partitura\Service\MateService;
use Partitura\Service\PrdService;
use Partitura\Service\SetupService;
use Partitura\Service\SpecService;
use Partitura\Service\Stack\LocalEnvironment;
use Partitura\Service\TestDatabaseService;
use Partitura\Support\App;
use Partitura\Support\Collection;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SharedRuntime;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:doctor', description: 'Diagnose Partitura installation and project setup')]
class DoctorCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly CodeQualityService $quality,
        private readonly PrdService $prd,
        private readonly SpecService $specs,
        private readonly HookService $hooks,
        private readonly MateService $mate,
        private readonly SetupService $setup,
        private readonly TestDatabaseService $testDatabase,
        private readonly LocalEnvironment $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('human', null, InputOption::VALUE_NONE, 'Print a readable table instead of the JSON envelope')
        ;
    }

    protected function handle(): int
    {
        $designSystems = SharedRuntime::designSystemsProjectPath();
        $qualityStatus = $this->quality->status();
        $skills = $this->mate->check();
        $firewall = $this->setup->firewall();

        $runtimePacks = (new Collection(SharedRuntime::packagedDocs()))
            ->filter(fn (string $file): bool => str_starts_with($file, 'runtime-'));

        $checks = [
            'config' => $this->config->hasProjectConfig(),
            'shared_runtime' => is_file(App::path('.partitura/shared-runtime.md')),
            'task_templates' => is_file(App::path('.partitura/task-templates.md')),
            'runtime_packs' => $runtimePacks->isNotEmpty() && $runtimePacks->every(
                fn (string $file): bool => is_file(SharedRuntime::projectDocPath($file))
            ),
            'design_systems' => is_dir($designSystems) && count(glob($designSystems.'/*') ?: []) > 0,
            'dev_docs_scaffold' => is_file(App::path('.partitura/docs/devs/README.md'))
                && is_file(App::path('.partitura/docs/devs/TEMPLATE.md')),
            'handbook_scaffold' => is_dir($this->config->projectDocsDirectory()),
            'backlog' => is_file($this->specs->backlogPath()),
            'prd' => $this->prd->exists(),
            'mate' => $skills['installed'] && $skills['initialized'],
            'routes' => $this->setup->hasRoutes(),
            // Nothing of the application asks who is there before Partitura does.
            'firewall' => $firewall === null,
            'settings_valid' => $this->config->settingsValid(),
            // Off, or a hooks.yaml that reads: with errors every transition is refused.
            'hooks' => $this->hooks->healthy(),
            'quality_cs_fixer' => $qualityStatus['cs_fixer_config'],
            'quality_phpstan' => $qualityStatus['phpstan_config'] && $qualityStatus['phpstan_level_ok'],
            'quality_packages' => $qualityStatus['composer_require_dev'][CodeQualityService::CS_FIXER_PACKAGE]
                && $qualityStatus['composer_require_dev'][CodeQualityService::PHPSTAN_PACKAGE],
            // The agents have the skills as this version wrote them.
            'skills' => $skills['ok'],
        ];

        // A warning, not a failure: the installation works. The tests are what is at risk.
        $danger = $this->testDatabase->danger();

        $local = $this->environment->describe(rtrim($this->config->projectRoot(), '/\\'));
        $missingSettings = $this->config->missingSettingKeys();
        $legacyProjectDocs = is_dir($this->config->absolutePath(ConfigService::LEGACY_PROJECT_DOCS_PATH));
        $healthy = $checks['config']
            && $checks['shared_runtime']
            && $checks['mate']
            && $checks['routes']
            && $checks['firewall']
            && $checks['settings_valid']
            && $checks['hooks']
            && $checks['quality_cs_fixer']
            && $checks['quality_phpstan']
            && $checks['quality_packages']
            && $checks['skills'];

        if ((bool) $this->option('human')) {
            $this->table(['Check', 'Status'], (new Collection($checks))
                ->map(fn (bool $ok, string $key): array => [$key, $ok ? 'OK' : 'MISSING'])
                ->values()
                ->all());

            if ($missingSettings !== []) {
                $this->warn(
                    'config.yaml is missing setting keys (package defaults apply): '.implode(', ', $missingSettings)
                    .'. Persist them with partitura:settings-set.'
                );
            }

            if (!$skills['ok']) {
                $this->warn(
                    'The agents do not hold the Partitura skills of this version'
                    .($skills['missing'] !== [] ? ' — missing: '.implode(', ', array_slice($skills['missing'], 0, 5)).(count($skills['missing']) > 5 ? ', …' : '') : '')
                    .($skills['stale'] !== [] ? ' — out of date: '.implode(', ', array_slice($skills['stale'], 0, 5)).(count($skills['stale']) > 5 ? ', …' : '') : '')
                    .'. Run partitura:update: it has Symfony AI Mate install them.'
                );
            }

            if ($firewall !== null) {
                $this->warn($firewall['message'].' '.$firewall['hint']);
            }

            if ($danger !== null) {
                $this->warn($danger['message'].' '.$danger['hint']);
            }

            if ($legacyProjectDocs) {
                $this->warn(
                    'A '.ConfigService::LEGACY_PROJECT_DOCS_PATH.' folder is still at the project root. Run partitura:update to move it into '
                    .$this->config->relativePath($this->config->projectDocsDirectory()).'/.'
                );
            }

            if ($local['name'] !== null) {
                $this->info('Runs on '.$local['name'].'. The console is `'.$this->config->consoleCommand().'`.');
            }

            $healthy
                ? $this->info('Partitura installation is healthy.')
                : $this->error('Partitura installation has problems. Run partitura:install, or partitura:update.');

            return $healthy ? self::SUCCESS : self::FAILURE;
        }

        return $this->success('doctor', [
            'healthy' => $healthy,
            'checks' => $checks,
            'dev_docs' => $this->config->devDocsStatus(),
            'quality' => $qualityStatus,
            'skills' => $skills,
            'firewall' => $firewall,
            'test_database' => $this->testDatabase->inspect(),
            'local_environment' => [...$local, 'console' => $this->config->consoleCommand()],
            'settings_missing_keys' => $missingSettings,
            'legacy_project_docs' => $legacyProjectDocs,
            'project_root' => $this->config->projectRoot(),
        ]);
    }
}
