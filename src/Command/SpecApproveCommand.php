<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\NotifyService;
use Partitura\Service\PlanService;
use Partitura\Service\SpecService;
use Partitura\Service\StoryBranchService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\StatusMoved;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-approve', description: 'Mark a reviewed spec as DONE after human approval')]
class SpecApproveCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly SpecService $specs,
        private readonly ConfigService $config,
        private readonly PlanService $plans,
        private readonly NotifyService $notify,
        private readonly StoryBranchService $branches,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('commit', null, InputOption::VALUE_OPTIONAL, 'Optional merge commit SHA to link (auto-detected from recent history when omitted)')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Approve even with incomplete plan tasks')
            ->addOption('no-land', null, InputOption::VALUE_NONE, 'Do not merge the story branch into its base (by default under GITFLOW it is)')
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

        if (($guard = $this->guardStatus($spec, [$this->config->status('review')], 'approve')) !== null) {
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
        }

        $commitOption = $this->option('commit');
        $commitSha = is_string($commitOption) && $commitOption !== '' ? $commitOption : null;
        $hookContext = $this->specHookContext($code, $spec, $this->config->status('done'));

        if (($blocked = $this->beforeHooks('spec.approved', $hookContext)) !== null) {
            return $blocked;
        }

        $commit = null;
        $from = [$this->config->status('review')];
        $approve = function () use ($code, $commitSha, $from, &$commit): void {
            $commit = $this->specs->approve($code, $commitSha, $from);
        };

        // Under GITFLOW the approval is recorded on the story branch and the
        // branch is merged into its base: the next story and the release start
        // from the approved work.
        try {
            $land = (bool) $this->option('no-land')
                ? (static function () use ($approve): array {
                    $approve();

                    return ['landed' => false, 'skipped' => true, 'reason' => '--no-land'];
                })()
                : $this->branches->land($code, $approve);
        } catch (StatusMoved $moved) {
            return $this->movedMeanwhile($moved);
        } catch (\RuntimeException $exception) {
            return $this->failure('E_NOT_FOUND', $exception->getMessage(), $this->exitForCode('E_NOT_FOUND'));
        }

        $title = trim((string) ($spec['title'] ?? $code));
        $notification = $this->safeNotify($this->notify, [
            'event' => 'spec_done',
            'title' => "{$code} approved — {$title}",
            'body' => 'Status: '.$this->config->status('done'),
            'url' => is_array($commit) ? ($commit['url'] ?? null) : null,
        ]);

        $this->afterHooks('spec.approved', $hookContext + ['commit' => $commit]);

        return $this->success('approve_result', [
            'code' => $code,
            'status' => $this->config->status('done'),
            'merge_commit' => $commit,
            'git' => $land,
            'notification' => $notification,
        ]);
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
