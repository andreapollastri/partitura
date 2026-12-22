<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CodeHistoryService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:code-log', description: 'Append a code change-history entry (files + line ranges) to .partitura/code-history.yaml')]
class CodeHistoryLogCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly CodeHistoryService $history,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'US-XXX the work belongs to')
            ->addOption('task', null, InputOption::VALUE_OPTIONAL, 'TASK-XX within the spec plan')
            ->addOption('skill', null, InputOption::VALUE_OPTIONAL, 'Partitura skill / phase name')
            ->addOption('commit', null, InputOption::VALUE_OPTIONAL, 'Explicit commit sha (diffed against its parent)')
            ->addOption('range', null, InputOption::VALUE_OPTIONAL, 'Explicit git range, e.g. develop..HEAD')
            ->addOption('note', null, InputOption::VALUE_OPTIONAL, 'Short note')
            ->addOption('ts', null, InputOption::VALUE_OPTIONAL, 'ISO timestamp override')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->codeHistoryEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Code change history is disabled (settings.code_history = NO).',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --code-history=YES'
            );
        }

        $entry = $this->history->log([
            'spec' => $this->option('spec'),
            'task' => $this->option('task'),
            'skill' => $this->option('skill'),
            'commit' => $this->option('commit'),
            'range' => $this->option('range'),
            'note' => $this->option('note'),
            'ts' => $this->option('ts'),
        ]);

        return $this->success('code_history', [
            'entry' => $entry,
            'path' => $this->history->path(),
        ]);
    }
}
