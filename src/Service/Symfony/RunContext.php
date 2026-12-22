<?php

declare(strict_types=1);

namespace Partitura\Service\Symfony;

use Partitura\Support\App;

/**
 * What the process was doing when it sent a mail or dumped a value: the
 * request it was answering, or the command of the console it was running.
 */
final class RunContext
{
    public static function describe(): string
    {
        try {
            if (App::runningInConsole()) {
                // The name of the command and no more: an argument may be a
                // password.
                $command = ((array) ($_SERVER['argv'] ?? []))[1] ?? null;

                return mb_substr('bin/console '.(is_string($command) && $command !== '' ? $command : '(no command)'), 0, 200);
            }

            $request = App::request();

            return mb_substr($request->method().' /'.ltrim($request->path(), '/'), 0, 200);
        } catch (\Throwable) {
            return '';
        }
    }
}
