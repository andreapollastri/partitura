<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\SpecService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * The sprint a spec is planned for, written on it in the backlog — or taken
 * off it, so the Board proposes one again.
 */
#[AsCommand(name: 'partitura:spec-sprint', description: 'Set or clear the sprint of a spec')]
class SpecSprintCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly SpecService $specs,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code, e.g. US-001')
            ->addArgument('sprint', InputArgument::REQUIRED, 'A positive sprint number, or none to clear it')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');
        $raw = strtolower(trim((string) $this->argument('sprint')));

        if ($raw === 'none' || $raw === 'clear' || $raw === '-') {
            $sprint = null;
        } elseif (preg_match('/^\d+$/', $raw) === 1 && (int) $raw > 0) {
            $sprint = (int) $raw;
        } else {
            return $this->failure(
                'E_INVALID_INPUT',
                "Invalid sprint: {$raw}.",
                $this->exitForCode('E_INVALID_INPUT'),
                'Give a positive integer (1, 2, 3…) or none to clear the sprint.'
            );
        }

        if ($this->specs->find($code) === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        $this->specs->setSprint($code, $sprint);

        return $this->success('spec_sprint', [
            'code' => $code,
            'sprint' => $sprint,
            'proposed' => false,
            'sprints' => $this->config->sprintsEnabled() ? 'YES' : 'NO',
            'hint' => $this->config->sprintsEnabled()
                ? null
                : 'The sprint is kept in the backlog; the Board and the Plan group by sprint once settings.sprints is YES (php bin/console partitura:settings-set --sprints=YES).',
        ]);
    }
}
