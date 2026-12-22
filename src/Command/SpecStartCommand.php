<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\NextStepService;
use Partitura\Service\SpecService;
use Partitura\Service\StoryBranchService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\StatusMoved;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-start', description: 'Move a planned spec to IN PROGRESS, on its feature branch')]
class SpecStartCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly SpecService $specs,
        private readonly ConfigService $config,
        private readonly StoryBranchService $branches,
        private readonly NextStepService $next,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Start even though a story it is blocked by is not implemented yet')
            ->addOption('no-branch', null, InputOption::VALUE_NONE, 'Leave git alone (by default, under Gitflow, the story is put on its feature branch)')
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

        if (($guard = $this->guardStatus($spec, [$this->config->status('planned')], 'start')) !== null) {
            return $guard;
        }

        $waiting = $this->branches->waitingOn($spec);

        if ($waiting !== [] && !(bool) $this->option('force')) {
            $names = implode(', ', array_map(static fn (array $row): string => $row['spec'].' ('.$row['status'].')', $waiting));

            return $this->failure(
                'E_PRECONDITION',
                "{$code} is blocked by {$names}: implement that first.",
                $this->exitForCode('E_PRECONDITION'),
                'partitura:spec-next --status=PLANNED picks a story whose blockers are implemented. --force starts it anyway.',
                ['waiting' => $waiting]
            );
        }

        $hookContext = $this->specHookContext($code, $spec, $this->config->status('in_progress'));

        if (($blocked = $this->beforeHooks('spec.started', $hookContext)) !== null) {
            return $blocked;
        }

        // The branch first: the status change is the story's, and lands on it.
        $git = (bool) $this->option('no-branch')
            ? ['ok' => true, 'skipped' => true, 'reason' => '--no-branch']
            : $this->branches->prepare($code);

        if (($git['ok'] ?? false) !== true) {
            return $this->failure(
                'E_PRECONDITION',
                (string) ($git['error'] ?? 'The story branch could not be prepared.'),
                $this->exitForCode('E_PRECONDITION'),
                'Fix it, then run spec-start again — or --no-branch to handle git by hand.',
                ['git' => $git]
            );
        }

        try {
            $this->specs->setStatus($code, $this->config->status('in_progress'), [$this->config->status('planned')]);
        } catch (StatusMoved $moved) {
            return $this->movedMeanwhile($moved);
        }

        $this->afterHooks('spec.started', $hookContext);

        return $this->success('status_result', [
            'code' => $code,
            'status' => $this->config->status('in_progress'),
            'git' => $git,
            // The first task, and the command that opens it: no second call to find it.
            'next' => $this->next->onStory($this->specs->find($code) ?? $spec),
        ]);
    }
}
