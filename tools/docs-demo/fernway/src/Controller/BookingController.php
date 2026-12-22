<?php

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\ClassSession;
use App\Entity\User;
use App\Service\BookClass;
use App\Service\CancelBooking;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class BookingController extends AbstractController
{
    #[Route('/sessions/{id}/bookings', name: 'booking_create', methods: ['POST'])]
    public function create(ClassSession $session, #[CurrentUser] User $member, BookClass $class): JsonResponse
    {
        $booking = $class->book($session, $member);

        return $this->json(['booking' => $booking->id, 'status' => $booking->status], 201);
    }

    #[Route('/bookings/{id}', name: 'booking_cancel', methods: ['DELETE'])]
    public function cancel(Booking $booking, #[CurrentUser] User $member, CancelBooking $class): JsonResponse
    {
        if ($booking->user !== $member) {
            throw $this->createAccessDeniedException();
        }

        $class->cancel($booking);

        return $this->json(['booking' => $booking->id, 'status' => $booking->status]);
    }
}
