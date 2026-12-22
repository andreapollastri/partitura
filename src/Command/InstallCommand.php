<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CodeQualityService;
use Partitura\Service\ConfigService;
use Partitura\Service\MateService;
use Partitura\Service\SetupService;
use Partitura\Support\App;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SharedRuntime;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:install', description: 'Initialize Partitura in the current Symfony project')]
class InstallCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly CodeQualityService $quality,
        private readonly SetupService $setup,
        private readonly MateService $mate,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connector', null, InputOption::VALUE_OPTIONAL, 'Active connector (`file` is the only one shipped)', 'file')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite existing project config')
            ->addOption('skip-mate', null, InputOption::VALUE_NONE, 'Do not run Symfony AI Mate, which installs the skills and the instructions of the agents')
            ->addOption('skip-composer', null, InputOption::VALUE_NONE, 'Scaffold quality files only; do not run composer require')
        ;
    }

    protected function handle(): int
    {
        if ($this->config->hasProjectConfig() && !$this->option('force')) {
            return $this->failure(
                'E_PRECONDITION',
                'Partitura is already installed.',
                $this->exitForCode('E_PRECONDITION'),
                'Run php bin/console partitura:update after a package upgrade, or partitura:install --force to overwrite .partitura/config.yaml.'
            );
        }

        SharedRuntime::refresh();

        $this->config->writeProjectConfig([
            'connector' => $this->option('connector'),
        ]);
        $this->config->ignoreTemporaryFiles();

        $routes = $this->setup->installRoutes();
        $qualityResult = $this->quality->install(
            (bool) $this->option('force'),
            !$this->option('skip-composer') && !App::environment('test')
        );

        $this->info('Partitura installed successfully.');
        $this->line('  - .partitura/config.yaml');
        $this->line('  - .partitura/shared-runtime.md');
        $this->line('  - .partitura/integrations.md');
        $this->line('  - .partitura/task-templates.md');
        $this->line('  - .partitura/client-materials/');
        $this->line('  - .partitura/legacy/');
        $this->line('  - .partitura/research/');
        $this->line('  - .partitura/design-systems/ (EasyAdmin, Sonata Admin, Symfony UX Toolkit, AdminLTE, shadcn/ui, Bootstrap 5, Tailwind, Material 3, Nordic SaaS, Fluent 2, Modern, Bold California, Berlin, New York, Zen references for mockups)');
        $this->line('  - .partitura/skills/ (.gitkeep)');
        $this->line('  - .partitura/docs/handbook/ (living handbook, filled when project_docs=YES)');

        if ($routes !== null) {
            $this->line('  - '.$routes.' (the pages, under '.SetupService::PREFIX.')');
        }

        foreach ($qualityResult['written'] as $file) {
            $this->line('  - '.$file);
        }

        if (($qualityResult['composer']['merged'] ?? false) === true) {
            $declared = $qualityResult['composer']['require_dev'] ?? [];
            $this->line('  - composer.json ('.($declared !== [] ? implode(', ', $declared).' declared for the next composer update; ' : '').'lint/analyse scripts)');
        } elseif (($qualityResult['composer']['scripts'] ?? []) !== []) {
            $this->line('  - composer.json scripts: '.implode(', ', $qualityResult['composer']['scripts']));
        }

        if (($qualityResult['packages']['installed'] ?? false) === true) {
            $this->info('PHPStan and PHP-CS-Fixer installed via Composer.');
        } elseif (($qualityResult['packages']['error'] ?? null) !== null) {
            $this->warn($qualityResult['packages']['error']);
        } elseif (($qualityResult['packages']['present'] ?? false) === true) {
            $this->line('PHPStan and PHP-CS-Fixer were already in the project: Composer was not run.');
        }

        $this->newLine();
        $this->line('Code quality gate: PHPStan level '.CodeQualityService::MIN_PHPSTAN_LEVEL.'+ and PHP-CS-Fixer (partitura:quality).');
        $this->newLine();
        $firewall = $this->setup->firewall();

        if ($firewall !== null) {
            $this->warn($firewall['message']);
            $this->line($firewall['hint']);
            $this->newLine();
        }

        $this->installSkills();
        $this->line('Then: /mate-partitura-inception for a new product, or /mate-partitura-adopt to write a PRD from the code that is already here.');
        $this->line('The dashboard is at '.SetupService::PREFIX.' once the application is served.');

        return self::SUCCESS;
    }

    /**
     * The skills and the instructions reach the agents through Symfony AI
     * Mate, as those of any other package do.
     */
    protected function installSkills(): void
    {
        if ($this->option('skip-mate') || App::environment('test')) {
            $this->line('Next: vendor/bin/mate init, then vendor/bin/mate discover, to give the skills and the instructions to the agents.');

            return;
        }

        $first = !$this->mate->initialized();
        $result = $this->mate->initialize();

        if (!$result['ok']) {
            $this->warn('Symfony AI Mate could not install the skills: '.$result['output']);
            $this->line('Run vendor/bin/mate init, then vendor/bin/mate discover.');

            return;
        }

        $this->info('Symfony AI Mate gave the agents the skills (.agents/skills/, .claude/skills/) and the instructions (AGENTS.md, CLAUDE.md).');

        if ($first) {
            $this->line('Mate added its own entries to composer.json. Run composer dump-autoload, and commit mate/, AGENTS.md, and CLAUDE.md.');
        }
    }
}
