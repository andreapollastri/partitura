<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\RoadmapService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * The public roadmap as the page shows it, with the state of the public
 * link — for the skills that keep it current when a version changes.
 */
#[AsCommand(name: 'partitura:roadmap-show', description: 'Show the public product roadmap derived from the releases')]
class RoadmapShowCommand extends PartituraCommand
{
    public function __construct(
        private readonly RoadmapService $roadmap,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $curated = $this->roadmap->read();

        return $this->success('roadmap', $this->roadmap->build() + [
            'public' => [
                'enabled' => $this->roadmap->enabled(),
                'url' => $this->roadmap->publicUrl(),
                'has_token' => $this->roadmap->token() !== null,
            ],
            'curated' => [
                'path' => $this->roadmap->path(),
                'intro' => $curated['intro'],
                'versions' => $curated['versions'],
            ],
            'left_out' => RoadmapService::LEFT_OUT,
        ]);
    }
}
