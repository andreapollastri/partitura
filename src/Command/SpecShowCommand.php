<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SpecService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-show', description: 'Show one spec and its tasks')]
class SpecShowCommand extends PartituraCommand
{
    public function __construct(
        private readonly SpecService $specs,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code, e.g. US-001')
            ->addOption('task', null, InputOption::VALUE_OPTIONAL, 'Return only this task id, e.g. TASK-01 — without the story body')
            ->addOption('story', null, InputOption::VALUE_NONE, 'With --task, return the story body as well')
            ->addOption('fields', null, InputOption::VALUE_OPTIONAL, 'Comma-separated task keys to keep (id is always kept)')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');
        $data = $this->specs->show($code);

        if ($data === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        $task = $this->option('task');
        $sliced = $this->specs->slice($data, is_string($task) ? $task : null, $this->option('fields') !== null ? (string) $this->option('fields') : null, (bool) $this->option('story'));

        if ($sliced === null) {
            return $this->failure(
                'E_NOT_FOUND',
                "Task {$task} not found on {$code}.",
                $this->exitForCode('E_NOT_FOUND')
            );
        }

        return $this->success('spec_detail', $sliced);
    }
}
