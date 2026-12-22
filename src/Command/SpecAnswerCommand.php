<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\DecisionService;
use Partitura\Service\SpecService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\StoryBody;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Answers one open question of a story: the box is ticked and the answer
 * written beside it, and — with the decision journal on — the answer is a
 * decision, so a later choice that contradicts it is flagged. A story with
 * no question left open can be planned.
 */
#[AsCommand(name: 'partitura:spec-answer', description: 'Answer an open question of a story')]
class SpecAnswerCommand extends PartituraCommand
{
    public function __construct(
        private readonly SpecService $specs,
        private readonly ConfigService $config,
        private readonly DecisionService $decisions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code, e.g. US-001')
            ->addArgument('question', InputArgument::REQUIRED, 'The question id, e.g. Q-1 or Q-003; #2 for the second of the list')
            ->addOption('answer', null, InputOption::VALUE_OPTIONAL, 'The answer, as the person gave it')
            ->addOption('source', null, InputOption::VALUE_OPTIONAL, 'chat or askquestion', 'askquestion')
            ->addOption('skill', null, InputOption::VALUE_OPTIONAL, 'The skill that asked')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');
        $question = trim((string) $this->argument('question'));
        $answer = trim((string) $this->option('answer'));

        if ($answer === '') {
            return $this->failure('E_INVALID_INPUT', 'An --answer is required.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $spec = $this->specs->find($code);

        if ($spec === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        $body = (string) ($spec['body'] ?? '');
        $asked = null;

        foreach (StoryBody::openQuestions($body) as $open) {
            if (strcasecmp($open['id'], $question) === 0) {
                $asked = $open;
            }
        }

        if ($asked === null) {
            return $this->failure(
                'E_NOT_FOUND',
                "Spec {$code} has no open question {$question}.",
                $this->exitForCode('E_NOT_FOUND'),
                'php bin/console partitura:spec-show '.$code.' lists the open questions under story.open_questions.'
            );
        }

        $this->specs->update($code, ['body' => StoryBody::answer($body, $asked['id'], $answer)]);

        $decision = null;

        if ($this->config->decisionLogEnabled()) {
            try {
                $decision = $this->decisions->log([
                    'topic' => "{$code} {$asked['id']}",
                    'label' => $asked['text'],
                    'question' => $asked['text'],
                    'value' => $answer,
                    'source' => (string) $this->option('source'),
                    'skill' => (string) $this->option('skill'),
                    'spec' => $code,
                ]);
            } catch (\InvalidArgumentException) {
                $decision = null;
            }
        }

        $left = StoryBody::openQuestions((string) ($this->specs->find($code)['body'] ?? ''));

        return $this->success('spec_answer', [
            'code' => $code,
            'question' => $asked['id'],
            'answer' => $answer,
            'decision' => $decision['id'] ?? null,
            'open_questions' => array_column($left, 'id'),
            'plannable' => $left === [],
        ]);
    }
}
