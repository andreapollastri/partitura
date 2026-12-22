<?php

declare(strict_types=1);

namespace FernwayDemo;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Runtime\RunnerInterface;
use Symfony\Component\Runtime\SymfonyRuntime;

/**
 * The runtime of the kit: the time is the story's (DEMO_NOW for a command, X-Demo-Now on a request of the
 * traffic), for Symfony's clock and for Carbon, and with DEMO_KIT the application boots on DemoKernel.
 */
final class StoryRuntime extends SymfonyRuntime
{
    public function __construct(array $options = [])
    {
        $now = $_SERVER['HTTP_X_DEMO_NOW'] ?? (getenv('DEMO_NOW') ?: '');
        if ('' !== $now) {
            self::freeze(new \DateTimeImmutable($now));
        }

        parent::__construct($options);
    }

    public static function freeze(\DateTimeImmutable $now): void
    {
        Clock::set(new MockClock($now));
        Carbon::setTestNow(Carbon::instance($now));
        CarbonImmutable::setTestNow(CarbonImmutable::instance($now));
    }

    public function getRunner(?object $application): RunnerInterface
    {
        if (isset($_SERVER['DEMO_KIT'])) {
            $application = match (true) {
                $application instanceof KernelInterface => self::kernel($application),
                $application instanceof Application => new Application(self::kernel($application->getKernel())),
                default => $application,
            };
        }

        return parent::getRunner($application);
    }

    private static function kernel(KernelInterface $kernel): DemoKernel
    {
        return new DemoKernel($kernel->getEnvironment(), $kernel->isDebug());
    }
}
