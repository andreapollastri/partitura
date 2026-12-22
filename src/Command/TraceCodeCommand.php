<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CodeTraceabilityService;
use Partitura\Service\ConfigService;
use Partitura\Service\PlanService;
use Partitura\Service\SpecService;
use Partitura\Support\Collection;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SpecCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:trace-code', description: 'Add spec/task and technical-documentation references to existing PHP methods')]
class TraceCodeCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly SpecService $specs,
        private readonly PlanService $plans,
        private readonly CodeTraceabilityService $traceability,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('spec', InputArgument::REQUIRED, 'User story/spec code, e.g. US-123')
            ->addOption('task', null, InputOption::VALUE_OPTIONAL, 'Optional plan task id, e.g. TASK-01')
            ->addOption('see', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Technical documentation path or URL (repeatable)')
            ->addOption('path', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'PHP file or directory to update (repeatable; default: app)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report changes without writing files')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->traceabilityCommentsEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Traceability comments are disabled.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable them with: php bin/console partitura:settings-set --traceability-comments=YES'
            );
        }

        $code = SpecCode::ensure((string) $this->argument('spec'));
        $spec = $this->specs->find($code);

        if ($spec === null) {
            return $this->failure(
                'E_NOT_FOUND',
                "Spec {$code} was not found.",
                $this->exitForCode('E_NOT_FOUND')
            );
        }

        $references = array_values(array_filter(array_map(
            static fn (mixed $reference): string => trim((string) $reference),
            (array) $this->option('see')
        )));

        if ($references === []) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide at least one --see technical documentation path or URL.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $title = trim((string) ($spec['title'] ?? ''));
        $trace = implode(' | ', array_filter([$code, $title]));
        $taskId = strtoupper(trim((string) ($this->option('task') ?? '')));

        if ($taskId !== '') {
            $plan = $this->plans->read($code);
            $task = (new Collection(is_array($plan['tasks'] ?? null) ? $plan['tasks'] : []))
                ->first(static fn (mixed $candidate): bool => is_array($candidate) && strtoupper((string) ($candidate['id'] ?? '')) === $taskId);

            if (!is_array($task)) {
                return $this->failure(
                    'E_NOT_FOUND',
                    "Task {$taskId} was not found in the plan for {$code}.",
                    $this->exitForCode('E_NOT_FOUND')
                );
            }

            $taskTitle = trim((string) ($task['title'] ?? ''));
            $trace .= ' | '.$taskId.($taskTitle !== '' ? ': '.$taskTitle : '');
        }

        $paths = array_values(array_filter(array_map(
            static fn (mixed $path): string => trim((string) $path),
            (array) $this->option('path')
        )));

        if ($paths === []) {
            $paths = ['app'];
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $this->traceability->apply($paths, $trace, $references, !$dryRun);

        if ($result['scanned_files'] === 0) {
            return $this->failure(
                'E_NOT_FOUND',
                'No PHP files were found in the requested paths.',
                $this->exitForCode('E_NOT_FOUND')
            );
        }

        return $this->success('code_traceability', $result + [
            'trace' => $trace,
            'references' => $references,
            'dry_run' => $dryRun,
        ]);
    }
}
