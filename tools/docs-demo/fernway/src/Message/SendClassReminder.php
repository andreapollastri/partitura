<?php

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

#[AsMessage('async')]
final readonly class SendClassReminder
{
    public function __construct(public int $bookingId)
    {
    }
}
