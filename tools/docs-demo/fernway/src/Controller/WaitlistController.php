<?php

namespace App\Controller;

use App\Entity\ClassSession;
use App\Entity\User;
use App\Entity\WaitlistEntry;
use App\Repository\WaitlistEntryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class WaitlistController extends AbstractController
{
    #[IsGranted('ROLE_USER')]
    #[Route('/sessions/{id}/waitlist', name: 'waitlist_join', methods: ['POST'])]
    public function __invoke(ClassSession $session, #[CurrentUser] User $member, WaitlistEntryRepository $waitlist, EntityManagerInterface $entityManager, ClockInterface $clock): JsonResponse
    {
        $entry = $waitlist->findOneBy(['classSession' => $session, 'user' => $member])
            ?? new WaitlistEntry($session, $member, $waitlist->lastPosition($session) + 1, $clock->now());
        $entityManager->persist($entry);
        $entityManager->flush();

        return $this->json(['position' => $entry->position], 201);
    }
}
