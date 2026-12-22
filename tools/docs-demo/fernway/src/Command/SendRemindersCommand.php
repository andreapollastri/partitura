<?php

namespace App\Command;

use App\Repository\ClassSessionRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand('fernway:send-reminders', 'Queue the reminders of the classes that start in two hours')]
#[AsCronTask('*/15 * * * *')]
final readonly class SendRemindersCommand
{
    public function __construct(private ClassSessionRepository $sessions, private ClockInterface $clock)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $from = $this->clock->now()->modify('+2 hours');
        $io->writeln($this->sessions->countStartingBetween($from, $from->modify('+15 minutes')).' classes to remind.');

        return 0;
    }
}
