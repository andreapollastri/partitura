<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ContextService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:context', description: 'Settings, paths, and the runtime files a skill reads at activation, minus what the session already loaded')]
class ContextCommand extends PartituraCommand
{
    public function __construct(
        private readonly ContextService $context,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('skill', InputArgument::REQUIRED, 'Skill being activated, with or without the partitura- prefix (implement, partitura-plan, a custom skill)')
            ->addOption('session', null, InputOption::VALUE_OPTIONAL, 'Token an earlier context call of this conversation returned')
            ->addOption('fresh', null, InputOption::VALUE_NONE, 'The conversation was compacted: forget what the session loaded and read everything again')
            ->addOption('with', null, InputOption::VALUE_OPTIONAL, 'Extra runtime packs, comma-separated (delivery-1, dev-docs, or a whole group such as delivery)')
        ;
    }

    protected function handle(): int
    {
        $with = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $this->option('with'))
        ), static fn (string $pack): bool => $pack !== ''));

        $session = $this->option('session');

        try {
            $data = $this->context->resolve(
                (string) $this->argument('skill'),
                is_string($session) ? trim($session) : null,
                (bool) $this->option('fresh'),
                $with
            );
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT'),
                'Name the skill as its slash command does, and packs as `.partitura/shared-runtime.md` lists them.'
            );
        }

        return $this->success('context', $data);
    }
}
