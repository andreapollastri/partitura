<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\PlanService;
use Partitura\Service\SpecService;
use Partitura\Service\VerifyService;
use Partitura\Support\App;
use Partitura\Support\PartituraCommand;
use Partitura\Support\StatusMoved;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-review', description: 'Move a spec to REVIEW after implementation')]
class SpecReviewCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly SpecService $specs,
        private readonly ConfigService $config,
        private readonly PlanService $plans,
        private readonly VerifyService $verify,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('note', null, InputOption::VALUE_OPTIONAL, 'Optional review note markdown')
            ->addOption('commit-type', null, InputOption::VALUE_OPTIONAL, 'Conventional commit type', 'chore')
            ->addOption('commit-summary', null, InputOption::VALUE_OPTIONAL, 'Optional commit summary')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Move to REVIEW even with incomplete plan tasks or criteria not yet verified')
            ->addOption('skill-hooks-done', null, InputOption::VALUE_OPTIONAL, 'Skill hooks of the before phase already run, comma-separated (settings.hooks)')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');
        $spec = $this->specs->find($code);

        if ($spec === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        if (($guard = $this->guardStatus($spec, [$this->config->status('in_progress')], 'review')) !== null) {
            return $guard;
        }

        if (!(bool) $this->option('force')) {
            $progress = $this->plans->taskProgress($code);

            if ($progress['total'] > 0 && $progress['done'] < $progress['total']) {
                return $this->failure(
                    'E_PRECONDITION',
                    "Spec {$code} has incomplete plan tasks ({$progress['done']}/{$progress['total']} done).",
                    $this->exitForCode('E_PRECONDITION'),
                    'Finish the remaining tasks via partitura:task-done, or pass --force to override.'
                );
            }

            $blocker = filter_var(App::option('verify.gate', true), FILTER_VALIDATE_BOOL)
                && ($this->config->settings()['testing'] ?? 'NORMAL') !== 'MINIMAL'
                ? $this->verify->reviewBlocker($code)
                : null;

            if ($blocker !== null) {
                return $this->failure(
                    'E_PRECONDITION',
                    "Spec {$code} is not verified against its acceptance criteria. {$blocker}",
                    $this->exitForCode('E_PRECONDITION'),
                    "php bin/console partitura:verify {$code} runs the story's tests (->group('{$code}'), each named after its AC-n) and checks the evidence of benchmark and manual criteria. --force overrides.",
                    ['verify' => $this->verify->last($code)['counts'] ?? null]
                );
            }
        }

        $hookContext = $this->specHookContext($code, $spec, $this->config->status('review'));

        if (($blocked = $this->beforeHooks('spec.review', $hookContext)) !== null) {
            return $blocked;
        }

        try {
            $this->specs->setStatus($code, $this->config->status('review'), [$this->config->status('in_progress')]);
        } catch (StatusMoved $moved) {
            return $this->movedMeanwhile($moved);
        }

        $this->afterHooks('spec.review', $hookContext);

        return $this->success('review_result', [
            'code' => $code,
            'status' => $this->config->status('review'),
            'note' => $this->option('note'),
            'commit' => [
                'type' => $this->option('commit-type'),
                'summary' => $this->option('commit-summary') ?: ($spec['title'] ?? $code),
            ],
        ]);
    }
}
