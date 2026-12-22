<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\NextStepService;
use Partitura\Service\NotifyService;
use Partitura\Service\PlanService;
use Partitura\Service\SpecService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:task-done', description: 'Mark one plan task as completed')]
class TaskDoneCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly PlanService $plans,
        private readonly NotifyService $notify,
        private readonly SpecService $specs,
        private readonly ConfigService $config,
        private readonly NextStepService $next,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addArgument('taskId', InputArgument::REQUIRED, 'Task id, e.g. TASK-01')
            ->addOption('commit', null, InputOption::VALUE_OPTIONAL, 'Optional git commit SHA to link (auto-detected from recent history when omitted)')
            ->addOption('skill-hooks-done', null, InputOption::VALUE_OPTIONAL, 'Skill hooks of the before phase already run, comma-separated (settings.hooks)')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');
        $taskId = (string) $this->argument('taskId');
        $commitOption = $this->option('commit');
        $commitSha = is_string($commitOption) && $commitOption !== '' ? $commitOption : null;
        $spec = $this->specs->find($code) ?? [];
        $hookContext = $this->specHookContext($code, $spec) + ['task' => $taskId];

        // A task the plan does not have fails below as it always did; the
        // hooks run only for a task that is there to be done.
        $plan = $this->plans->read($code);
        $known = is_array($plan) && in_array($taskId, array_column(is_array($plan['tasks'] ?? null) ? $plan['tasks'] : [], 'id'), true);

        if ($known && ($blocked = $this->beforeHooks('task.done', $hookContext)) !== null) {
            return $blocked;
        }

        try {
            $commit = $this->plans->markTaskDone($code, $taskId, $commitSha);
        } catch (\RuntimeException $exception) {
            return $this->failure('E_NOT_FOUND', $exception->getMessage(), $this->exitForCode('E_NOT_FOUND'));
        }

        $notification = $this->safeNotify($this->notify, [
            'event' => 'task_done',
            'title' => "{$code} {$taskId} done",
            'body' => is_array($commit) ? ('commit '.($commit['short_sha'] ?? $commit['sha'] ?? '')) : null,
            'url' => is_array($commit) ? ($commit['url'] ?? null) : null,
        ]);

        $this->afterHooks('task.done', $hookContext + ['commit' => $commit]);

        $data = [
            'code' => $code,
            'task_id' => $taskId,
            'status' => 'DONE',
            'commit' => $commit,
            'notification' => $notification,
            'progress' => $this->plans->taskProgress($code),
        ];

        // A task done on a story nobody started is worth a word: its time and
        // its branch are missing. The task is done all the same.
        if (strtoupper((string) ($spec['status'] ?? '')) === strtoupper($this->config->status('in_progress'))) {
            // What comes after, in the same answer: the next task, or the verification.
            $data['next'] = $this->next->onStory($spec);
        } elseif ($spec !== []) {
            $data['warnings'] = ["{$code} is ".($spec['status'] ?? '(none)').", not {$this->config->status('in_progress')}: run partitura:next."];
        }

        return $this->success('task_done_result', $data);
    }

    /**
     * @param array{event: string, title: string, body?: string|null, url?: string|null} $payload
     *
     * @return array<string, mixed>|null
     */
    protected function safeNotify(NotifyService $notify, array $payload): ?array
    {
        try {
            return $notify->send($payload);
        } catch (\Throwable) {
            return null;
        }
    }
}
