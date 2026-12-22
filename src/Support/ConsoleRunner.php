<?php

declare(strict_types=1);

namespace Partitura\Support;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The console of the application, run from inside it: by a tool of the MCP
 * server, by a page of the dashboard.
 */
final class ConsoleRunner
{
    private ?Application $application = null;

    public function __construct(private readonly KernelInterface $kernel)
    {
    }

    public function has(string $command): bool
    {
        return $this->application()->has($command);
    }

    public function definition(string $command): ?InputDefinition
    {
        if (!$this->has($command)) {
            return null;
        }

        $found = $this->application()->get($command);

        return ($found instanceof LazyCommand ? $found->getCommand() : $found)->getDefinition();
    }

    /**
     * @param array<string, mixed> $parameters arguments by name, options with their dashes
     *
     * @return array{0: int, 1: string} the exit code, and what it printed
     */
    public function run(string $command, array $parameters = []): array
    {
        $input = new ArrayInput(['command' => $command, ...$parameters]);
        $input->setInteractive(false);
        $output = new BufferedOutput();

        return [$this->application()->run($input, $output), $output->fetch()];
    }

    private function application(): Application
    {
        if ($this->application === null) {
            $this->application = new Application($this->kernel);
            $this->application->setAutoExit(false);
        }

        return $this->application;
    }
}
