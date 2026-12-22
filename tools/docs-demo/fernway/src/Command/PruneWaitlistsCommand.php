<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand('fernway:prune-waitlists', 'Drop the waitlist entries of classes that already started')]
#[AsCronTask('0 * * * *', jitter: 60)]
final readonly class PruneWaitlistsCommand
{
    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $pruned = $this->connection->executeStatement(
            'DELETE FROM waitlist_entry WHERE promoted_at IS NULL AND class_session_id IN (SELECT id FROM class_session WHERE starts_at < ?)',
            [$this->clock->now()->format('Y-m-d H:i:s')],
        );
        $io->writeln("{$pruned} entries pruned.");

        return 0;
    }
}
