<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CodeQualityService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:quality', description: 'Run PHP-CS-Fixer and PHPStan (level '.CodeQualityService::MIN_PHPSTAN_LEVEL.'+)')]
class QualityCommand extends PartituraCommand
{
    public function __construct(
        private readonly CodeQualityService $quality,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('fix', null, InputOption::VALUE_NONE, 'Apply PHP-CS-Fixer fixes instead of check-only mode (under quality_scope CHANGED, to the changed files only)')
            ->addOption('baseline', null, InputOption::VALUE_NONE, 'Write phpstan-baseline.neon with the errors the project has today and include it from the PHPStan config')
        ;
    }

    protected function handle(): int
    {
        $status = $this->quality->status();

        if (!$status['phpstan_level_ok']) {
            return $this->failure(
                'E_INVALID_INPUT',
                'PHPStan level must be at least '.CodeQualityService::MIN_PHPSTAN_LEVEL.'.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Set level: '.CodeQualityService::MIN_PHPSTAN_LEVEL.' (or higher) in phpstan.dist.neon. Never lower without an explicit human waiver.'
            );
        }

        if (!$status['cs_fixer_binary'] || !$status['phpstan_binary']) {
            return $this->failure(
                'E_PRECONDITION',
                'PHP-CS-Fixer or PHPStan is not installed.',
                $this->exitForCode('E_PRECONDITION'),
                'Run partitura:install (or composer require --dev '.CodeQualityService::CS_FIXER_PACKAGE.' '.CodeQualityService::PHPSTAN_PACKAGE.' '.CodeQualityService::PHPSTAN_SYMFONY_PACKAGE.').'
            );
        }

        if ((bool) $this->option('baseline')) {
            return $this->baseline($this->quality);
        }

        $fix = (bool) $this->option('fix');
        $presented = $this->quality->present($this->quality->run($fix), $this->output->isVerbose());

        if (($presented['ok'] ?? false) !== true) {
            $hint = match (true) {
                $fix => 'What --fix could format is formatted: fix the findings that are left by hand, then run partitura:quality.',
                $presented['scope'] === 'CHANGED' => 'Fix the PHP-CS-Fixer/PHPStan findings, or run partitura:quality --fix to format the changed files.',
                default => 'Fix PHP-CS-Fixer/PHPStan findings or run partitura:quality --fix for formatting. On a codebase never formatted: settings-set --quality-scope=CHANGED and partitura:quality --baseline.',
            };

            if ($presented['scope'] === 'CHANGED' && !$presented['baseline'] && $presented['phpstan']['ok'] !== true) {
                $hint .= ' PHPStan has no baseline: partitura:quality --baseline keeps the errors the project already had out of the gate.';
            }

            return $this->failure(
                'E_QUALITY',
                'Code quality checks failed.',
                self::FAILURE,
                $hint,
                $presented
            );
        }

        return $this->success('quality', $presented);
    }

    protected function baseline(CodeQualityService $quality): int
    {
        $result = $quality->baseline();

        if ($result['ok'] !== true) {
            return $this->failure(
                'E_QUALITY',
                $result['config'] === null ? 'No PHPStan config to include the baseline from.' : 'The PHPStan baseline could not be written.',
                self::FAILURE,
                $result['config'] === null ? 'Run partitura:install first: it writes phpstan.dist.neon.' : 'Run vendor/bin/phpstan analyse to see why it stops.',
                ['output' => $result['output']]
            );
        }

        unset($result['output']);

        return $this->success('quality-baseline', $result);
    }
}
