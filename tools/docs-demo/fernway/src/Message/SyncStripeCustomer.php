<?php

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

#[AsMessage('async')]
final readonly class SyncStripeCustomer
{
    public function __construct(public int $memberId)
    {
    }
}
