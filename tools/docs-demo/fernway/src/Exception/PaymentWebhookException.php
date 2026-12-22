<?php

namespace App\Exception;

use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;

/** Unrecoverable: a key Stripe refuses is refused at the next try too. */
class PaymentWebhookException extends \RuntimeException implements UnrecoverableExceptionInterface
{
    public static function stripe(int $status, string $message, int $memberId): self
    {
        return new self("Stripe answered {$status} for customer of member {$memberId}: {$message}");
    }
}
