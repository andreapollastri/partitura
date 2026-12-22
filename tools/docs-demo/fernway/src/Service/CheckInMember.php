<?php

namespace App\Service;

use App\Entity\Booking;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class CheckInMember
{
    public function __construct(private EntityManagerInterface $entityManager, private ClockInterface $clock, private LoggerInterface $logger)
    {
    }

    public function checkIn(Booking $booking): void
    {
        $booking->checkedInAt = $this->clock->now();
        $this->entityManager->flush();
        $this->logger->info('Member checked in', ['booking' => $booking->id, 'session' => $booking->classSession->id]);
    }
}
