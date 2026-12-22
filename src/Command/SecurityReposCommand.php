<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:security-repos', description: 'List the repositories of the scanner (Aikido or Hackly), and say which one is this project')]
class SecurityReposCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('search', null, InputOption::VALUE_OPTIONAL, 'Only the repositories whose name holds this')
            ->addOption('use', null, InputOption::VALUE_OPTIONAL, 'The repository that is this project, by id or name — kept for every machine')
            ->addOption('forget', null, InputOption::VALUE_NONE, 'Forget the repository chosen with --use')
        ;
    }

    protected function handle(): int
    {
        if (($off = $this->scannerOff($this->security)) !== null) {
            return $off;
        }

        try {
            if ($this->option('forget')) {
                $this->security->forgetRepository();

                return $this->success('security_repos', ['provider' => $this->security->provider(), 'action' => 'forget']);
            }

            $use = trim((string) $this->option('use'));

            if ($use !== '') {
                return $this->success('security_repos', ['provider' => $this->security->provider(), 'action' => 'use', 'repository' => $this->security->useRepository($use)]);
            }

            return $this->success('security_repos', $this->security->repositories(trim((string) $this->option('search'))));
        } catch (\Throwable $e) {
            return $this->failed($this->security, $e);
        }
    }
}
