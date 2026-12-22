<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\SpecQueueService;
use Partitura\Service\SpecService;
use Partitura\Service\VersionService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-next', description: 'Auto-select the first eligible spec: the version the work is on first, then by priority and code')]
class SpecNextCommand extends PartituraCommand
{
    public function __construct(
        private readonly SpecService $specs,
        private readonly ConfigService $config,
        private readonly VersionService $versions,
        private readonly SpecQueueService $queue,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('status', null, InputOption::VALUE_OPTIONAL, 'Status filter (defaults to TODO)')
            ->addOption('release', null, InputOption::VALUE_OPTIONAL, 'Only the stories of this version (x.y.z), or of none (none)')
            ->addOption('task', null, InputOption::VALUE_OPTIONAL, 'Return only this task id, e.g. TASK-01 — without the story body')
            ->addOption('story', null, InputOption::VALUE_NONE, 'With --task, return the story body as well')
            ->addOption('fields', null, InputOption::VALUE_OPTIONAL, 'Comma-separated task keys to keep (id is always kept)')
        ;
    }

    protected function handle(): int
    {
        $status = $this->option('status') ?? $this->config->status('todo');
        $asked = trim((string) ($this->option('release') ?? ''));
        $selected = null;

        if ($asked !== '') {
            $selected = $this->versions->enabled() ? $this->versions->selection($asked) : [];

            if ($selected === []) {
                return $this->failure(
                    'E_NOT_FOUND',
                    "No version {$asked} in the release ledger.",
                    $this->exitForCode('E_NOT_FOUND'),
                    'List the versions with: php bin/console partitura:release-list'
                );
            }
        }

        ['data' => $data, 'waiting' => $waiting, 'current' => $current] = $this->queue->first((string) $status, $selected);

        if ($data === null) {
            return $this->failure(
                'E_PRECONDITION',
                $asked !== '' ? "No eligible specs found for status {$status} in version {$asked}." : "No eligible specs found for status {$status}.",
                $this->exitForCode('E_PRECONDITION'),
                $waiting !== []
                    ? 'Every planned story waits for a blocker to be implemented: plan and implement those first.'
                    : 'partitura:next says what the work waits for. Create specs with mate-partitura-spec or add items via partitura:spec-add.',
                $waiting !== [] ? ['waiting' => $waiting] : null
            );
        }

        $task = $this->option('task');
        $sliced = $this->specs->slice($data, is_string($task) ? $task : null, $this->option('fields') !== null ? (string) $this->option('fields') : null, (bool) $this->option('story'));

        if ($sliced === null) {
            return $this->failure(
                'E_NOT_FOUND',
                "Task {$task} not found on ".($data['spec']['code'] ?? 'spec').'.',
                $this->exitForCode('E_NOT_FOUND')
            );
        }

        if ($this->versions->enabled()) {
            $sliced['release'] = [
                'version' => $this->versions->assignments()[(string) ($data['spec']['code'] ?? '')] ?? null,
                'current' => $current,
            ];
        }

        if ($waiting !== []) {
            $sliced['waiting'] = $waiting;
        }

        return $this->success('spec_detail', $sliced);
    }
}
