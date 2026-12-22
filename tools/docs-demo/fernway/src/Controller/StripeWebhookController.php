<?php

namespace App\Controller;

use App\Entity\Payment;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class StripeWebhookController extends AbstractController
{
    #[Route('/stripe/webhook', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request, EntityManagerInterface $entityManager, ClockInterface $clock, LoggerInterface $logger): JsonResponse
    {
        $event = $request->toArray();

        if ('checkout.session.completed' === ($event['type'] ?? null)) {
            $payment = $entityManager->getRepository(Payment::class)->findOneBy(['providerReference' => $event['data']['object']['id'] ?? '']);
            $payment?->succeed($clock->now());
            $entityManager->flush();
            $logger->info('Stripe checkout completed', ['payment' => $payment?->id]);
        }

        return $this->json(['received' => true]);
    }
}
