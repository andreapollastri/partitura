<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Aikido\AikidoException;
use Partitura\Service\AikidoService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:aikido-issues', description: 'Download the open findings of Aikido for this repository, with what was decided about each')]
class AikidoIssuesCommand extends PartituraCommand
{
    public function __construct(
        private readonly AikidoService $aikido,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('severity', null, InputOption::VALUE_OPTIONAL, 'Lowest severity to list: critical, high, medium, or low')
            ->addOption('type', null, InputOption::VALUE_OPTIONAL, 'One kind of finding: open_source, leaked_secret, sast, iac, …')
            ->addOption('new', null, InputOption::VALUE_NONE, 'Only the findings nobody decided about')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'List at most this many, the most severe first')
            ->addOption('report', null, InputOption::VALUE_NONE, 'Write the findings to {paths.security')
            ->addOption('gate', null, InputOption::VALUE_NONE, 'Exit 1 when the verdict of the gate is FAIL')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->aikidoEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Aikido is off for this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --aikido=YES'
            );
        }

        try {
            // One download: the report is about every finding, the list
            // about the ones that were asked for.
            $all = $this->aikido->findings();
            $findings = $this->aikido->findings([
                'severity' => $this->option('severity'),
                'type' => $this->option('type'),
                'new' => (bool) $this->option('new'),
                'limit' => is_numeric($this->option('limit')) ? (int) $this->option('limit') : null,
            ], false);
        } catch (AikidoException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            return $this->failure('E_INVALID_INPUT', $e->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        $findings['report'] = $this->option('report') ? $this->aikido->writeReport($all)['relative'] : null;

        $this->success('aikido_issues', $findings);

        return $this->option('gate') && $findings['gate']['verdict'] === 'FAIL' ? self::FAILURE : self::SUCCESS;
    }
}
