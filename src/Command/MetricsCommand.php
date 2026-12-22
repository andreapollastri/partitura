<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\MetricsService;
use Partitura\Support\Collection;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:metrics', description: 'Report backlog and plan progress metrics')]
class MetricsCommand extends PartituraCommand
{
    public function __construct(
        private readonly MetricsService $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('human', null, InputOption::VALUE_NONE, 'Print a readable table instead of the JSON envelope')
        ;
    }

    protected function handle(): int
    {
        $metrics = $this->service->flat();

        if ((bool) $this->option('human')) {
            $this->table(['Metric', 'Value'], (new Collection($metrics))
                ->map(fn (mixed $value, string $key): array => [
                    $key,
                    is_array($value) ? json_encode($value) : (string) $value,
                ])
                ->values()
                ->all());

            return self::SUCCESS;
        }

        return $this->success('metrics', $metrics);
    }
}
