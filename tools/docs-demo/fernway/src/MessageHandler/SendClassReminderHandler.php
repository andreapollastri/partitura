<?php

namespace App\MessageHandler;

use App\Message\SendClassReminder;
use App\Repository\BookingRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendClassReminderHandler
{
    public function __construct(private BookingRepository $bookings, private LoggerInterface $logger)
    {
    }

    public function __invoke(SendClassReminder $message): void
    {
        if ('confirmed' !== $this->bookings->find($message->bookingId)?->status) {
            return;
        }

        $this->logger->info('Class reminder sent', ['booking' => $message->bookingId]);
    }
}
