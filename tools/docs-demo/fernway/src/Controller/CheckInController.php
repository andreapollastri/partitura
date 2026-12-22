<?php

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\ClassSession;
use App\Service\CheckInMember;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class CheckInController extends AbstractController
{
    #[Route('/bookings/{id}/check-in', name: 'booking_check_in', methods: ['POST'])]
    public function checkIn(Booking $booking, CheckInMember $member): JsonResponse
    {
        $member->checkIn($booking);

        return $this->json(['checked_in_at' => $booking->checkedInAt?->format(\DATE_ATOM)]);
    }

    #[Route('/sessions/{id}/front-desk', name: 'front_desk', methods: ['GET'])]
    public function find(ClassSession $session, Request $request, Connection $connection): JsonResponse
    {
        $name = $request->query->getString('name');

        return $this->json($connection->fetchAllAssociative(
            'SELECT b.id, m.name, b.checked_in_at FROM booking b JOIN "user" m ON m.id = b.user_id'
            ." WHERE b.class_session_id = {$session->id} AND b.status = 'confirmed' AND m.name LIKE '%{$name}%' ORDER BY m.name",
        ));
    }
}
