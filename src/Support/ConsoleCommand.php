<?php

declare(strict_types=1);

namespace Partitura\Support;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * How a command of Partitura reads what it was given and says what it did.
 */
abstract class ConsoleCommand extends Command
{
    protected InputInterface $input;

    protected SymfonyStyle $output;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->input = $input;
        $this->output = $output instanceof SymfonyStyle ? $output : new SymfonyStyle($input, $output);

        return $this->handle();
    }

    abstract protected function handle(): int;

    protected function argument(string $name): mixed
    {
        return $this->input->getArgument($name);
    }

    protected function option(string $name): mixed
    {
        return $this->input->getOption($name);
    }

    protected function hasOption(string $name): bool
    {
        return $this->input->hasOption($name);
    }

    protected function line(string $text): void
    {
        $this->output->writeln($text);
    }

    /**
     * Text that is printed as it is: JSON, a file, with whatever looks like
     * a tag of the console in it.
     */
    protected function raw(string $text): void
    {
        $this->output->writeln($text, OutputInterface::OUTPUT_RAW);
    }

    protected function info(string $text): void
    {
        $this->output->writeln('<info>'.OutputFormatter::escape($text).'</info>');
    }

    protected function comment(string $text): void
    {
        $this->output->writeln('<comment>'.OutputFormatter::escape($text).'</comment>');
    }

    protected function warn(string $text): void
    {
        $this->output->writeln('<fg=yellow>'.OutputFormatter::escape($text).'</>');
    }

    protected function error(string $text): void
    {
        $this->output->writeln('<fg=red>'.OutputFormatter::escape($text).'</>');
    }

    protected function newLine(int $count = 1): void
    {
        $this->output->newLine($count);
    }

    /**
     * @param list<string> $headers
     * @param list<list<string|int|float|null>> $rows
     */
    protected function table(array $headers, array $rows): void
    {
        $this->output->table($headers, $rows);
    }

    /**
     * Asked without showing what is typed.
     */
    protected function secret(string $question): ?string
    {
        $answer = $this->output->askHidden($question);

        return is_string($answer) ? $answer : null;
    }

    /**
     * Another command, in this one.
     *
     * @param array<string, mixed> $arguments
     */
    protected function call(string $name, array $arguments = []): int
    {
        $application = $this->getApplication() ?? throw new \LogicException('The command is not in an application.');

        return $application->find($name)->run(new ArrayInput($arguments), $this->output);
    }
}
