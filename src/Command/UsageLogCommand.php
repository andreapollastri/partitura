<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\UsageService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:usage-log', description: 'Append a Lucille usage ledger entry (tokens + time)')]
class UsageLogCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly ConfigService $config,
        private readonly UsageService $usage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('category', null, InputOption::VALUE_OPTIONAL, 'analysis|planning|implementation|support|feature|review|ship|other', 'other')
            ->addOption('tokens', null, InputOption::VALUE_OPTIONAL, 'Token count for this session slice', '0')
            ->addOption('minutes', null, InputOption::VALUE_OPTIONAL, 'Wall-clock minutes', '0')
            ->addOption('skill', null, InputOption::VALUE_OPTIONAL, 'Partitura skill name')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'Optional US-XXX')
            ->addOption('user', null, InputOption::VALUE_OPTIONAL, 'Override actor (defaults to git user)')
            ->addOption('note', null, InputOption::VALUE_OPTIONAL, 'Short note')
            ->addOption('estimated', null, InputOption::VALUE_NONE, 'Mark tokens/minutes as estimates')
            ->addOption('ts', null, InputOption::VALUE_OPTIONAL, 'ISO timestamp override')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->lucilleEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Lucille is explicitly excluded (settings.lucille = NO).',
                $this->exitForCode('E_PRECONDITION'),
                'Re-enable with: php bin/console partitura:settings-set --lucille=YES'
            );
        }

        try {
            $entry = $this->usage->log([
                'category' => $this->option('category'),
                'tokens' => $this->option('tokens'),
                'minutes' => $this->option('minutes'),
                'skill' => $this->option('skill'),
                'spec' => $this->option('spec'),
                'user' => $this->option('user') ?: null,
                'note' => $this->option('note'),
                'estimated' => (bool) $this->option('estimated'),
                'ts' => $this->option('ts'),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        return $this->success('usage_entry', [
            'entry' => $entry,
            'ledger' => $this->usage->ledgerPath(),
        ]);
    }
}
