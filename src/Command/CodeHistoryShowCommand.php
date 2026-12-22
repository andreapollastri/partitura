<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CodeHistoryService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:code-history', description: 'Read-only: where the codebase has been worked on — entries and per-file touchpoints from .partitura/code-history.yaml')]
class CodeHistoryShowCommand extends PartituraCommand
{
    public function __construct(
        private readonly CodeHistoryService $history,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Filter to entries that touched this path (substring match)')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'Filter to a US-XXX')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'Cap the returned entry list', '0')
        ;
    }

    protected function handle(): int
    {
        $entries = $this->history->query([
            'file' => $this->option('file'),
            'spec' => $this->option('spec'),
            'limit' => (int) $this->option('limit'),
        ]);

        return $this->success('code_history', [
            'entries' => $entries,
            'dashboard' => $this->history->dashboard(),
            'path' => $this->history->path(),
        ]);
    }
}
