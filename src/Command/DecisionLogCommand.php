<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\DecisionService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:decision-log', description: 'Append a user decision to the journal (.partitura/decisions.yaml) and report any regression against earlier choices')]
class DecisionLogCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly DecisionService $decisions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('topic', null, InputOption::VALUE_OPTIONAL, 'What the decision is about (e.g. "background color")')
            ->addOption('value', null, InputOption::VALUE_OPTIONAL, 'The chosen value (e.g. "orange")')
            ->addOption('label', null, InputOption::VALUE_OPTIONAL, 'Human label for the topic (defaults to --topic)')
            ->addOption('question', null, InputOption::VALUE_OPTIONAL, 'The question that was asked, when applicable')
            ->addOption('rationale', null, InputOption::VALUE_OPTIONAL, 'Why this choice was made')
            ->addOption('source', null, InputOption::VALUE_OPTIONAL, 'chat|askquestion', 'chat')
            ->addOption('skill', null, InputOption::VALUE_OPTIONAL, 'Partitura skill / phase name')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'Optional US-XXX')
            ->addOption('supersedes', null, InputOption::VALUE_OPTIONAL, 'Id of the prior decision this overrides')
            ->addOption('ts', null, InputOption::VALUE_OPTIONAL, 'ISO timestamp override')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->decisionLogEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'The decision journal is disabled (settings.decision_log = NO).',
                $this->exitForCode('E_PRECONDITION'),
                'Re-enable with: php bin/console partitura:settings-set --decision-log=YES'
            );
        }

        $topic = (string) ($this->option('topic') ?? '');
        $value = (string) ($this->option('value') ?? '');

        $conflicts = $this->decisions->conflicts($topic, $value);

        try {
            $entry = $this->decisions->log([
                'topic' => $topic,
                'value' => $value,
                'label' => $this->option('label'),
                'question' => $this->option('question'),
                'rationale' => $this->option('rationale'),
                'source' => $this->option('source'),
                'skill' => $this->option('skill'),
                'spec' => $this->option('spec'),
                'supersedes' => $this->option('supersedes'),
                'ts' => $this->option('ts'),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        return $this->success('decision', [
            'decision' => $entry,
            'conflicts' => $conflicts,
            'has_regression' => $conflicts !== [] && $entry['supersedes'] === null,
            'path' => $this->decisions->path(),
        ]);
    }
}
