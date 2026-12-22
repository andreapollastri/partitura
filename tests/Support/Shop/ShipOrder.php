<?php

declare(strict_types=1);

namespace Partitura\Tests\Support\Shop;

use Symfony\Component\Messenger\Attribute\AsMessage;

/** A message that names its transport itself. */
#[AsMessage('async')]
final class ShipOrder
{
}
