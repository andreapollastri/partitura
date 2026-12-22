<?php

namespace App\Mail;

use App\Entity\Booking;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

class WaitlistPromoted extends TemplatedEmail
{
    public function __construct(Booking $booking)
    {
        parent::__construct();

        $session = $booking->classSession;
        $this->to(new Address($booking->user->email, $booking->user->name))
            ->subject(\sprintf("A spot opened: you're in %s, %s", $session->classType->name, $session->startsAt->format('D j M, H:i')))
            ->htmlTemplate('mail/booking_confirmed.html.twig')
            ->context(['booking' => $booking, 'promoted' => true]);
    }
}
