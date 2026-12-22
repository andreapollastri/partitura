<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\FrontendBriefService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SpecCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:frontend-brief', description: 'Write the brief the frontend team builds a spec from (frontend.mode handoff): story, frontend tasks, API contract, mockups')]
class FrontendBriefCommand extends PartituraCommand
{
    public function __construct(
        private readonly FrontendBriefService $briefs,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('task', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only these frontend tasks (repeat, or comma-separated)')
            ->addOption('stdout', null, InputOption::VALUE_NONE, 'Return the brief in the envelope instead of writing it')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');

        if (!SpecCode::isValid($code)) {
            return $this->failure('E_INVALID_INPUT', "Invalid spec code: {$code}.", $this->exitForCode('E_INVALID_INPUT'));
        }

        $tasks = [];

        foreach ((array) $this->option('task') as $value) {
            foreach (explode(',', (string) $value) as $task) {
                if (trim($task) !== '') {
                    $tasks[] = strtoupper(trim($task));
                }
            }
        }

        try {
            $brief = $this->briefs->build($code, array_values(array_unique($tasks)), !(bool) $this->option('stdout'));
        } catch (\RuntimeException $exception) {
            $notFound = str_contains($exception->getMessage(), 'not found');

            return $this->failure(
                $notFound ? 'E_NOT_FOUND' : 'E_PRECONDITION',
                $exception->getMessage(),
                $this->exitForCode($notFound ? 'E_NOT_FOUND' : 'E_PRECONDITION')
            );
        }

        return $this->success('frontend-brief', array_filter($brief, static fn (mixed $value): bool => $value !== null));
    }
}
