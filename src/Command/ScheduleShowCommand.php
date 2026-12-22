<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ScheduleService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:schedule-show', description: 'The delivery forecast: open specs in the order they are delivered, every date against it, and what its inputs lack')]
class ScheduleShowCommand extends PartituraCommand
{
    public function __construct(
        private readonly ScheduleService $schedule,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('only', null, InputOption::VALUE_OPTIONAL, 'Parts to keep, comma-separated: queue, epics, deadlines, releases, alerts, findings')
        ;
    }

    protected function handle(): int
    {
        $only = array_values(array_filter(array_map(
            'trim',
            explode(',', strtolower((string) $this->option('only')))
        ), static fn (string $part): bool => $part !== ''));

        $unknown = array_diff($only, ScheduleService::PARTS);

        if ($unknown !== []) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Unknown part: '.implode(', ', $unknown).'.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Parts: '.implode(', ', ScheduleService::PARTS).'.'
            );
        }

        $data = $this->schedule->show();

        if ($only !== []) {
            $data = array_diff_key($data, array_flip(array_diff(ScheduleService::PARTS, $only)));
        }

        return $this->success('schedule', $data);
    }
}
