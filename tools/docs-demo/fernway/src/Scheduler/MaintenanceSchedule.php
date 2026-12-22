<?php

namespace App\Scheduler;

use App\Message\GenerateMonthlyInvoices;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('maintenance')]
final readonly class MaintenanceSchedule implements ScheduleProviderInterface
{
    public function __construct(private LockFactory $locks)
    {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->lock($this->locks->createLock('schedule-maintenance'))
            ->with(
                RecurringMessage::cron('30 3 * * *', new RunCommandMessage('cache:pool:prune')),
                RecurringMessage::cron('0 0 * * *', new RunCommandMessage('messenger:failed:remove --all --force')),
                RecurringMessage::cron('0 6 1 * *', new GenerateMonthlyInvoices()),
            );
    }
}
