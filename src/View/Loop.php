<?php

declare(strict_types=1);

namespace Partitura\View;

/**
 * Where a page is in the list it is going through.
 */
final class Loop
{
    public bool $first = true;

    public bool $last = false;

    public function __construct(
        public int $index = 0,
        public readonly int $count = 0,
    ) {
    }
}
