<?php

namespace App\Controller;

use App\Entity\ClassSession;
use App\Entity\Studio;
use App\Repository\BookingRepository;
use App\Repository\ClassSessionRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TimetableController extends AbstractController
{
    #[Route('/studios/{slug:studio}/timetable', name: 'timetable', methods: ['GET'])]
    public function __invoke(Studio $studio, ClassSessionRepository $sessions, BookingRepository $bookings, ClockInterface $clock, LoggerInterface $logger): Response
    {
        $classes = $sessions->week($studio, $clock->now()->modify('monday this week')->setTime(0, 0));

        dump(\count($classes));

        $week = array_map(static fn (ClassSession $session): array => [
            'id' => $session->id,
            'starts_at' => $session->startsAt->format('Y-m-d H:i:s'),
            'room' => $session->room,
            'left' => $bookings->spotsLeft($session),
        ], $classes);

        dump(\array_slice(array_values(array_filter($week, static fn (array $row): bool => $row['left'] <= 5)), 0, 3));

        // One query for the week, and one more for the spots of every class.
        if (\count($week) > 10) {
            $logger->warning('Slow query on timetable', ['studio' => $studio->slug, 'queries' => 1 + \count($week)]);
        }

        return $this->render('timetable/week.html.twig', ['studio' => $studio, 'week' => $week]);
    }
}
