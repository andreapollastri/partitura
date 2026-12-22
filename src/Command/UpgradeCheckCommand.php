<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\UpgradeService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:upgrade-check', description: 'Readiness of the project for a Symfony, PHP, or database upgrade: dependencies, pinned versions, code to change, criticalities')]
class UpgradeCheckCommand extends PartituraCommand
{
    public function __construct(
        private readonly UpgradeService $upgrades,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('symfony', null, InputOption::VALUE_OPTIONAL, 'Target Symfony, e.g. 8.2 or 7.4; a major alone is its newest minor')
            ->addOption('php', null, InputOption::VALUE_OPTIONAL, 'Target PHP version, e.g. 8.4')
            ->addOption('php-from', null, InputOption::VALUE_OPTIONAL, 'The PHP the project is on, when composer.json does not say it')
            ->addOption('db', null, InputOption::VALUE_OPTIONAL, 'Target database, e.g. pgsql:17, mysql:8.4, mariadb:11.4')
            ->addOption('db-from', null, InputOption::VALUE_OPTIONAL, 'The database of today when the server does not answer, e.g. mysql:5.7')
            ->addOption('offline', null, InputOption::VALUE_NONE, 'Read the lock only; do not ask Packagist which releases support the target')
            ->addOption('report', null, InputOption::VALUE_NONE, 'Write the readiness report to {paths.upgrades}')
            ->addOption('gate', null, InputOption::VALUE_NONE, 'Exit 1 when the verdict is blocked')
        ;
    }

    protected function handle(): int
    {
        try {
            $check = $this->upgrades->check([
                'symfony' => $this->stringOption('symfony'),
                'php' => $this->stringOption('php'),
                'php_from' => $this->stringOption('php-from'),
                'db' => $this->stringOption('db'),
                'db_from' => $this->stringOption('db-from'),
            ], (bool) $this->option('offline'));
        } catch (\InvalidArgumentException $e) {
            return $this->failure('E_INVALID_INPUT', $e->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        $check['report'] = $this->option('report')
            ? $this->config->relativePath($this->upgrades->writeReport($check))
            : null;

        $this->success('upgrade_check', $check);

        return $this->option('gate') && $check['verdict'] === 'blocked' ? self::FAILURE : self::SUCCESS;
    }

    protected function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
