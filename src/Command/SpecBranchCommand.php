<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SpecService;
use Partitura\Service\StoryBranchService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-branch', description: 'Put a story on its feature branch — from its release branch or develop, with the branches of the stories it is blocked by merged in — or land it')]
class SpecBranchCommand extends PartituraCommand
{
    public function __construct(
        private readonly SpecService $specs,
        private readonly StoryBranchService $branches,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('land', null, InputOption::VALUE_NONE, 'Merge the story branch into its base instead (GITFLOW; under GITFLOW_PUSH the pull request does it)')
            ->addOption('force', null, InputOption::VALUE_NONE, 'With --land, merge even though the branch holds the work of a story that is not approved yet')
            ->addOption('sync', null, InputOption::VALUE_NONE, 'Also merge what the base gained since the branch left it (a pull request that no longer merges); git fetch first for what was merged on the forge')
            ->addOption('no-checkout', null, InputOption::VALUE_NONE, 'Create the branch without switching to it')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');

        if ($this->specs->find($code) === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        if ((bool) $this->option('land')) {
            $landed = $this->branches->land($code, null, (bool) $this->option('force'));

            if (($landed['skipped'] ?? false) !== true && ($landed['landed'] ?? false) !== true && !isset($landed['pending'])) {
                return $this->failure('E_PRECONDITION', (string) ($landed['reason'] ?? 'The story could not be merged.'), $this->exitForCode('E_PRECONDITION'), null, $landed);
            }

            return $this->success('spec_branch', ['code' => strtoupper($code), 'land' => $landed]);
        }

        $result = $this->branches->prepare($code, !(bool) $this->option('no-checkout'), (bool) $this->option('sync'));

        if (($result['ok'] ?? false) !== true) {
            return $this->failure('E_PRECONDITION', (string) ($result['error'] ?? 'The story branch could not be prepared.'), $this->exitForCode('E_PRECONDITION'), null, $result);
        }

        return $this->success('spec_branch', ['code' => strtoupper($code), 'git' => $result]);
    }
}
