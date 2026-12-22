<?php

declare(strict_types=1);

namespace Partitura\Tests\Support\Shop;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\Messenger\ServiceCallMessage;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Scheduler\Trigger\CallbackMessageProvider;

/** What the application of the suite has the Scheduler do. */
#[AsSchedule('default')]
final class Tasks implements ScheduleProviderInterface
{
    public static int $called = 0;

    public function getSchedule(): Schedule
    {
        return (new Schedule())->add(
            RecurringMessage::cron('0 2 * * *', new RunCommandMessage('invoices:send --force')),
            RecurringMessage::every('1 minute', new ServiceCallMessage(self::class, 'prune')),
            RecurringMessage::cron('30 6 1 * *', new RedispatchMessage(new SendInvoice(), 'async'), new \DateTimeZone('Europe/Rome')),
            RecurringMessage::cron('0 * * * *', new CallbackMessageProvider(static function (): array {
                ++self::$called;

                return [];
            }, 'reminders')),
        );
    }

    public function prune(): void
    {
    }
}
