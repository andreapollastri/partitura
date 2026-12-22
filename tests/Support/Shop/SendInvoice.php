<?php

declare(strict_types=1);

namespace Partitura\Tests\Support\Shop;

/** A message the application of the suite dispatches. */
final class SendInvoice
{
    public function __construct(public readonly int $order = 42)
    {
    }
}
