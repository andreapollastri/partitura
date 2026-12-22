<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\UsageService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:schedule-set', description: 'Record Lucille deadlines or schedule drift notes')]
class ScheduleSetCommand extends PartituraCommand
{
    public function __construct(
        private readonly UsageService $usage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('deadline', null, InputOption::VALUE_OPTIONAL, 'YYYY-MM-DD delivery date')
            ->addOption('label', null, InputOption::VALUE_OPTIONAL, 'Milestone label', 'Deadline')
            ->addOption('status', null, InputOption::VALUE_OPTIONAL, 'on_track|at_risk|delayed|done', 'on_track')
            ->addOption('release', null, InputOption::VALUE_OPTIONAL, 'Release the deadline is for (X.Y.Z): it is measured against the forecast of that release, not of the whole backlog')
            ->addOption('note', null, InputOption::VALUE_OPTIONAL, 'Note for the deadline or a free-standing schedule note')
            ->addOption('note-only', null, InputOption::VALUE_NONE, 'Record a schedule note without a deadline')
        ;
    }

    protected function handle(): int
    {
        try {
            if ((bool) $this->option('note-only')) {
                $note = $this->usage->addScheduleNote([
                    'status' => $this->option('status'),
                    'note' => $this->option('note'),
                ]);

                return $this->success('schedule_note', [
                    'note' => $note,
                    'schedule' => $this->usage->schedule(),
                ]);
            }

            if (!$this->option('deadline')) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    'Provide --deadline=YYYY-MM-DD or --note-only with --note=.',
                    $this->exitForCode('E_INVALID_INPUT')
                );
            }

            $deadline = $this->usage->setDeadline([
                'deadline' => $this->option('deadline'),
                'label' => $this->option('label'),
                'status' => $this->option('status'),
                'note' => $this->option('note'),
                'release' => $this->option('release'),
            ]);

            return $this->success('schedule_deadline', [
                'deadline' => $deadline,
                'schedule' => $this->usage->schedule(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }
    }
}
