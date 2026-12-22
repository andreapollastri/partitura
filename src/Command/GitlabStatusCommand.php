<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\GitlabService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:gitlab-status', description: 'Probe optional GitLab integration (glab CLI, auth, origin remote)')]
class GitlabStatusCommand extends PartituraCommand
{
    public function __construct(
        private readonly GitlabService $gitlab,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        return $this->success('gitlab_status', $this->gitlab->status());
    }
}
