<?php

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

#[AsMessage('waitlist')]
final readonly class PromoteWaitlist
{
    public function __construct(public int $classSessionId)
    {
    }
}
