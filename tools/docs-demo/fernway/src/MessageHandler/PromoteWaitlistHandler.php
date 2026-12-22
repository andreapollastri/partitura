<?php

namespace App\MessageHandler;

use App\Entity\Booking;
use App\Mail\WaitlistPromoted;
use App\Message\PromoteWaitlist;
use App\Repository\BookingRepository;
use App\Repository\ClassSessionRepository;
use App\Repository\WaitlistEntryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PromoteWaitlistHandler
{
    public function __construct(
        private ClassSessionRepository $sessions,
        private WaitlistEntryRepository $waitlist,
        private BookingRepository $bookings,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(PromoteWaitlist $message): void
    {
        $session = $this->sessions->find($message->classSessionId);
        $entry = $session ? $this->waitlist->next($session) : null;
        if (null === $entry || 0 === $this->bookings->spotsLeft($session)) {
            return;
        }

        dump(['entry' => $entry->id, 'class_session' => $session->id, 'user' => $entry->user->id, 'position' => $entry->position]);

        $booking = $this->bookings->findOneBy(['classSession' => $session, 'user' => $entry->user])
            ?? new Booking($session, $entry->user, $this->clock->now());
        $booking->confirm();
        $entry->promotedAt = $this->clock->now();
        $this->entityManager->persist($booking);
        $this->entityManager->flush();

        $this->logger->info('Waitlist promotion', ['session' => $session->id, 'member' => $entry->user->id, 'position' => $entry->position]);
        $this->mailer->send(new WaitlistPromoted($booking));
    }
}
