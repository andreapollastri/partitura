<?php

namespace App\MessageHandler;

use App\Entity\User;
use App\Exception\PaymentWebhookException;
use App\Message\SyncStripeCustomer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsMessageHandler]
final readonly class SyncStripeCustomerHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'STRIPE_SECRET_KEY')]
        private string $secretKey,
    ) {
    }

    public function __invoke(SyncStripeCustomer $message): void
    {
        $member = $this->entityManager->find(User::class, $message->memberId);
        if (null === $member) {
            return;
        }

        $response = $this->httpClient->request('POST', 'https://api.stripe.com/v1/customers', [
            'auth_bearer' => $this->secretKey,
            'body' => ['email' => $member->email, 'name' => $member->name],
        ]);

        if (400 <= $status = $response->getStatusCode()) {
            throw PaymentWebhookException::stripe($status, $response->toArray(false)['error']['message'] ?? '', $message->memberId);
        }
    }
}
