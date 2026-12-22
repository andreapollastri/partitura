<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\GithubService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:github-status', description: 'Probe optional GitHub integration (gh CLI, auth, origin remote)')]
class GithubStatusCommand extends PartituraCommand
{
    public function __construct(
        private readonly GithubService $github,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        return $this->success('github_status', $this->github->status());
    }
}
