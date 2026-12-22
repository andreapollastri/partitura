<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SpecService;
use Partitura\Service\VersionService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-list', description: 'List backlog specs and summary metadata')]
class SpecListCommand extends PartituraCommand
{
    public function __construct(
        private readonly SpecService $specs,
        private readonly VersionService $versions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('status', null, InputOption::VALUE_OPTIONAL, 'Filter by workflow status')
            ->addOption('release', null, InputOption::VALUE_OPTIONAL, 'Filter by version: x.y.z, several comma-separated, or none')
            ->addOption('open', null, InputOption::VALUE_NONE, 'Leave out the stories already done: they are counted in the summary')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'List only the first N')
            ->addOption('tldr', null, InputOption::VALUE_NONE, 'Add the TL;DR of each story — the story in a line')
            ->addOption('full', null, InputOption::VALUE_NONE, 'Every field of every spec, bodies and status history included')
        ;
    }

    protected function handle(): int
    {
        $status = $this->option('status');
        $limit = $this->option('limit');

        if ($limit !== null && (!ctype_digit((string) $limit) || (int) $limit < 1)) {
            return $this->failure('E_INVALID_INPUT', '--limit takes a whole number, 1 or more.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $asked = $this->versions->enabled() ? trim((string) ($this->option('release') ?? '')) : '';
        $limit = $limit === null ? null : (int) $limit;
        // A version is picked after the list is made: the limit counts its stories, not the backlog's.
        $data = $this->option('full')
            ? $this->specs->list($status)
            : $this->specs->overview($status, (bool) $this->option('tldr'), (bool) $this->option('open'), $asked === '' ? $limit : null);

        if (!$this->versions->enabled()) {
            return $this->success('spec_list', $data);
        }

        // Each spec says the version it targets.
        $assigned = $this->versions->assignments();
        $selected = $asked !== '' ? $this->versions->selection($asked) : [];

        if ($asked !== '' && $selected === []) {
            return $this->failure(
                'E_NOT_FOUND',
                "No version {$asked} in the release ledger.",
                $this->exitForCode('E_NOT_FOUND'),
                'List the versions with: php bin/console partitura:release-list'
            );
        }

        $items = [];

        foreach ($data['items'] as $item) {
            $item['release'] = $assigned[(string) ($item['code'] ?? '')] ?? null;

            if ($selected === [] || in_array($item['release'] ?? VersionService::NONE, $selected, true)) {
                $items[] = $item;
            }
        }

        $data['items'] = $asked !== '' && $limit !== null ? array_slice($items, 0, $limit) : $items;

        // The summary stays the backlog's: `last_code` numbers the next spec.
        if ($selected !== []) {
            $data['release'] = ['versions' => $selected, 'count' => count($items)];
        }

        return $this->success('spec_list', $data);
    }
}
