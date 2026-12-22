<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\HookService;
use Partitura\Support\Envelope;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:hook-list', description: 'List and check the workflow hooks of .partitura/hooks.yaml')]
class HookListCommand extends PartituraCommand
{
    public function __construct(
        private readonly HookService $hooks,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('event', null, InputOption::VALUE_OPTIONAL, 'Only this event (task.done, spec.review, …)')
        ;
    }

    protected function handle(): int
    {
        $event = $this->option('event');
        $event = is_string($event) && trim($event) !== '' ? trim($event) : null;

        if ($event !== null && !array_key_exists($event, HookService::EVENTS)) {
            return $this->failure(
                'E_INVALID_INPUT',
                "Unknown event {$event}.",
                $this->exitForCode('E_INVALID_INPUT'),
                'Events: '.implode(', ', array_keys(HookService::EVENTS)).'.'
            );
        }

        $listing = $this->hooks->listing($event);

        // A file with errors answers like a failed validation: the listing,
        // and an exit code a CI step can stop on.
        $this->line(Envelope::success('hook_list', $listing));

        return $listing['ok'] ? self::SUCCESS : $this->exitForCode('E_INVALID_INPUT');
    }
}
