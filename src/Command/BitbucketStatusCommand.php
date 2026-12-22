<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\BitbucketService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:bitbucket-status', description: 'Probe optional Bitbucket Cloud integration (tokens, origin remote)')]
class BitbucketStatusCommand extends PartituraCommand
{
    public function __construct(
        private readonly BitbucketService $bitbucket,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        return $this->success('bitbucket_status', $this->bitbucket->status());
    }
}
