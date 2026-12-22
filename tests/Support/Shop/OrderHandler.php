<?php

declare(strict_types=1);

namespace Partitura\Tests\Support\Shop;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** What the application of the suite does with an order. */
#[AsMessageHandler]
final class OrderHandler
{
    public function __invoke(ShipOrder $message): void
    {
    }
}
