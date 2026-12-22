<?php

declare(strict_types=1);

namespace FernwayDemo;

use App\Message\SyncStripeCustomer;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Messenger\MessageBusInterface;

/** Queues the Stripe customer sync of a member, as the checkout of US-010 does. */
#[AsCommand('fernway:demo-dispatch')]
final readonly class DispatchCommand
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function __invoke(#[Argument] int $member): int
    {
        $this->bus->dispatch(new SyncStripeCustomer($member));

        return 0;
    }
}
