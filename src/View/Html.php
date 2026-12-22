<?php

declare(strict_types=1);

namespace Partitura\View;

/**
 * Text that is HTML already: a page prints it as it is.
 */
final class Html implements \Stringable
{
    public function __construct(private readonly string $html)
    {
    }

    /**
     * A text in a page: what it holds is read, never run.
     */
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    public function __toString(): string
    {
        return $this->html;
    }
}
