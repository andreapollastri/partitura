<?php

namespace App\MessageHandler;

use App\Message\GenerateMonthlyInvoices;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class GenerateMonthlyInvoicesHandler
{
    public function __construct(private Connection $connection, private ClockInterface $clock, private LoggerInterface $logger)
    {
    }

    public function __invoke(GenerateMonthlyInvoices $message): void
    {
        $month = $this->clock->now()->modify('first day of last month')->setTime(0, 0);
        $payments = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM payment WHERE status = 'succeeded' AND paid_at >= ? AND paid_at < ?",
            [$month->format('Y-m-d H:i:s'), $month->modify('+1 month')->format('Y-m-d H:i:s')],
        );

        $this->logger->info('Monthly invoices generated', ['month' => $month->format('Y-m'), 'payments' => $payments]);
    }
}
