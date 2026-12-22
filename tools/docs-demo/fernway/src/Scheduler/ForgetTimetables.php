<?php

namespace App\Scheduler;

use Symfony\Component\Scheduler\Attribute\AsCronTask;
use Symfony\Contracts\Cache\CacheInterface;

/** A timetable is kept for the day it was asked on. */
#[AsCronTask('5 0 * * *')]
final readonly class ForgetTimetables
{
    public function __construct(private CacheInterface $cache)
    {
    }

    public function __invoke(): void
    {
        $this->cache->delete('timetable');
    }
}
