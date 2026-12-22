<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\DecisionService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:decision-check', description: 'Read-only: show prior decisions for a topic and flag regressions against a candidate value')]
class DecisionCheckCommand extends PartituraCommand
{
    public function __construct(
        private readonly DecisionService $decisions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('topic', null, InputOption::VALUE_OPTIONAL, 'Topic to look up (e.g. "background color")')
            ->addOption('value', null, InputOption::VALUE_OPTIONAL, 'Candidate new value — conflicts are earlier choices that differ from it')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'Cap the returned history length', '0')
        ;
    }

    protected function handle(): int
    {
        $topic = trim((string) ($this->option('topic') ?? ''));

        if ($topic === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide --topic.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $value = (string) ($this->option('value') ?? '');
        $limit = max(0, (int) $this->option('limit'));

        $history = $this->decisions->history($topic);

        if ($limit > 0 && count($history) > $limit) {
            $history = array_slice($history, 0, $limit);
        }

        $conflicts = $value !== '' ? $this->decisions->conflicts($topic, $value) : [];

        return $this->success('decision_check', [
            'topic' => $this->decisions->normalizeTopic($topic),
            'value' => $value !== '' ? $value : null,
            'history' => $history,
            'conflicts' => $conflicts,
            'has_regression' => $conflicts !== [],
            'path' => $this->decisions->path(),
        ]);
    }
}
