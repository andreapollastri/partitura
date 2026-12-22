<?php

declare(strict_types=1);

namespace Partitura\View;

use Symfony\Component\HttpFoundation\Response;

/**
 * A page: one of `templates/`, drawn with what the controller found.
 */
final class View extends Response
{
    /**
     * @param array<string, mixed> $data
     */
    public static function make(string $template, array $data = [], int $status = 200): self
    {
        return new self((new Renderer())->render($template, $data), $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
