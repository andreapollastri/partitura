<?php

declare(strict_types=1);

namespace FernwayDemo;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/** A request of the traffic names its member in X-Demo-Member. */
final readonly class DemoMember
{
    public function __construct(private EntityManagerInterface $entityManager, private TokenStorageInterface $tokens)
    {
    }

    // After the firewall (8), which would put its own empty token back.
    #[AsEventListener(KernelEvents::REQUEST, priority: 7)]
    public function signIn(RequestEvent $event): void
    {
        $id = $event->getRequest()->headers->get('X-Demo-Member');
        if (null !== $id && null !== $member = $this->entityManager->find(User::class, (int) $id)) {
            $this->tokens->setToken(new PostAuthenticationToken($member, 'main', $member->getRoles()));
        }
    }
}
