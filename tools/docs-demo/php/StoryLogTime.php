<?php

declare(strict_types=1);

namespace FernwayDemo;

use Monolog\LogRecord;
use Symfony\Component\Clock\Clock;

/** Monolog stamps a line with PHP's own clock: here it takes the story's. */
final class StoryLogTime
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(datetime: Clock::get()->now()->setTimezone(new \DateTimeZone('UTC')));
    }
}
