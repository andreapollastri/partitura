<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\EconomicsService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:economics-show', description: 'Show the Economics quote, tax, payback, and SaaS forecast')]
class EconomicsShowCommand extends PartituraCommand
{
    public function __construct(
        private readonly EconomicsService $economics,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('format', null, InputOption::VALUE_OPTIONAL, 'json, md (internal report), or quote (client proposal)', 'json')
        ;
    }

    protected function handle(): int
    {
        $format = strtolower(trim((string) $this->option('format')));

        if ($format === 'md') {
            $this->line($this->economics->reportMarkdown());

            return self::SUCCESS;
        }

        if ($format === 'quote') {
            $this->line($this->economics->quoteMarkdown());

            return self::SUCCESS;
        }

        return $this->success('economics', $this->economics->snapshot());
    }
}
