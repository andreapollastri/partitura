<?php

namespace App\Service;

use App\Entity\Booking;
use App\Message\PromoteWaitlist;
use App\Repository\WaitlistEntryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class CancelBooking
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WaitlistEntryRepository $waitlist,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function cancel(Booking $booking): void
    {
        $session = $booking->classSession;
        $now = $this->clock->now();
        $minutes = intdiv($session->startsAt->getTimestamp() - $now->getTimestamp(), 60);

        $booking->cancel($now);
        $this->entityManager->flush();

        if ($minutes < $session->classType->studio->lateCancelMinutes) {
            $this->logger->warning('Late cancellation: class credit used', ['booking' => $booking->id, 'minutes_before' => $minutes]);
        } else {
            $this->logger->info('Booking cancelled', ['booking' => $booking->id, 'session' => $session->id]);
        }

        if (null !== $this->waitlist->next($session)) {
            $this->bus->dispatch(new PromoteWaitlist($session->id));
        }
    }
}
