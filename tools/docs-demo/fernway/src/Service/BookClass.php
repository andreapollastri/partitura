<?php

namespace App\Service;

use App\Entity\Booking;
use App\Entity\ClassSession;
use App\Entity\User;
use App\Exception\ClassFullException;
use App\Mail\BookingConfirmed;
use App\Message\SendClassReminder;
use App\Repository\BookingRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final readonly class BookClass
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BookingRepository $bookings,
        private MailerInterface $mailer,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function book(ClassSession $session, User $member): Booking
    {
        $booking = $this->entityManager->wrapInTransaction(function () use ($session, $member): Booking {
            $this->entityManager->lock($session, LockMode::PESSIMISTIC_WRITE);
            $booked = $this->bookings->countConfirmed($session);
            if ($booked >= $session->capacity) {
                throw ClassFullException::for($session, $booked);
            }

            $this->entityManager->persist($booking = new Booking($session, $member, $this->clock->now()));

            return $booking;
        });

        $left = $this->bookings->spotsLeft($session);
        $this->logger->info('Booking confirmed', ['booking' => $booking->id, 'session' => $session->id, 'member' => $member->id, 'spots_left' => $left]);
        if ($left > 0 && $left <= 2) {
            $this->logger->warning('Class nearly full', ['session' => $session->id, 'spots_left' => $left]);
        }

        $this->mailer->send(new BookingConfirmed($booking));
        $this->bus->dispatch(new SendClassReminder($booking->id), [
            DelayStamp::delayFor($this->clock->now()->diff($session->startsAt->modify('-2 hours'))),
        ]);

        return $booking;
    }
}
