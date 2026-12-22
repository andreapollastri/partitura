<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Aikido\AikidoException;
use Partitura\Service\AikidoService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:aikido-plan', description: 'Group the findings of Aikido the user confirmed by kind and fix, one triage handoff for each group')]
class AikidoPlanCommand extends PartituraCommand
{
    public function __construct(
        private readonly AikidoService $aikido,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('ids', null, InputOption::VALUE_OPTIONAL, 'Comma-separated finding ids confirmed for resolution')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->aikidoEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Aikido is off for this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --aikido=YES'
            );
        }

        $raw = trim((string) $this->option('ids'));

        if ($raw === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Name the findings to plan.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Example: php bin/console partitura:aikido-plan --ids=24,31'
            );
        }

        $ids = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $part): bool => $part !== ''));

        try {
            $plan = $this->aikido->resolutionPlan($ids);
        } catch (AikidoException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            return $this->failure('E_INVALID_INPUT', $e->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        $this->success('aikido_plan', $plan);

        return self::SUCCESS;
    }
}
