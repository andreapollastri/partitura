<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\HookService;
use Partitura\Service\SpecService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:hook-run', description: 'Fire the workflow hooks of one event without changing any state')]
class HookRunCommand extends PartituraCommand
{
    public function __construct(
        private readonly HookService $hooks,
        private readonly SpecService $specs,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('event', InputArgument::REQUIRED, 'Event (ship, task.done, spec.review, …)')
            ->addOption('phase', null, InputOption::VALUE_OPTIONAL, 'before or after', 'before')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'Spec code the hooks are told about')
            ->addOption('task', null, InputOption::VALUE_OPTIONAL, 'Task id the hooks are told about')
            ->addOption('release', null, InputOption::VALUE_OPTIONAL, 'Release version the hooks are told about')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List what would run, and run nothing')
        ;
    }

    protected function handle(): int
    {
        $event = trim((string) $this->argument('event'));
        $phase = strtolower(trim((string) $this->option('phase')));

        if (!array_key_exists($event, HookService::EVENTS)) {
            return $this->failure(
                'E_INVALID_INPUT',
                "Unknown event {$event}.",
                $this->exitForCode('E_INVALID_INPUT'),
                'Events: '.implode(', ', array_keys(HookService::EVENTS)).'.'
            );
        }

        if (!in_array($phase, HookService::PHASES, true)) {
            return $this->failure(
                'E_INVALID_INPUT',
                "Unknown phase {$phase}.",
                $this->exitForCode('E_INVALID_INPUT'),
                'Phases: '.implode(', ', HookService::PHASES).'.'
            );
        }

        $context = $this->eventContext($this->specs);

        if ((bool) $this->option('dry-run')) {
            $definitions = $this->hooks->definitions();

            return $this->success('hook_run_result', [
                'event' => $event,
                'phase' => $phase,
                'dry_run' => true,
                'active' => $this->hooks->active(),
                'ok' => $definitions['ok'],
                'would_run' => $definitions['hooks'][$event][$phase] ?? [],
                'environment' => $this->hooks->environment($event, $phase, $context),
                'findings' => $definitions['findings'],
            ]);
        }

        if (!$this->hooks->active()) {
            return $this->success('hook_run_result', [
                'event' => $event,
                'phase' => $phase,
                'active' => false,
                'ran' => [],
                'skills' => [],
                'hint' => 'Hooks are off (settings.hooks, or PARTITURA_HOOKS_ENABLED on this machine): nothing ran. --dry-run lists what would.',
            ]);
        }

        $report = $this->hooks->fire($event, $phase, $context);

        if ($report !== null && $report['blocked']) {
            return $this->failure(
                'E_PRECONDITION',
                (string) $report['reason'],
                $this->exitForCode('E_PRECONDITION'),
                $report['hint'],
                ['hooks' => ['event' => $event, $phase => $this->hookPhase($report)]]
            );
        }

        return $this->success('hook_run_result', [
            'event' => $event,
            'phase' => $phase,
            'active' => true,
            'ran' => $report['ran'] ?? [],
            'skills' => $report['skills'] ?? [],
            'warnings' => $report['warnings'] ?? [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function eventContext(SpecService $specs): array
    {
        $context = [];
        $code = $this->option('spec');

        if (is_string($code) && trim($code) !== '') {
            $code = trim($code);
            $context = $this->specHookContext($code, $specs->find($code) ?? []);
        }

        foreach (['task', 'release'] as $key) {
            $value = $this->option($key);

            if (is_string($value) && trim($value) !== '') {
                $context[$key] = trim($value);
            }
        }

        return $context;
    }
}
