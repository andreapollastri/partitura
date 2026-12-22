<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SearchService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Searches everything Partitura keeps — stories, tasks, the PRD, decisions,
 * versions, documents, mockups, the inception, skills, settings — the
 * search of the dashboard, for an agent or a terminal.
 */
#[AsCommand(name: 'partitura:search', description: 'Search stories, tasks, the PRD, decisions, versions, documents, and more')]
class SearchCommand extends PartituraCommand
{
    public function __construct(
        private readonly SearchService $search,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('query', InputArgument::IS_ARRAY | InputArgument::REQUIRED, 'Words to find, all of them; a code (US-012, TASK-03, FR-004) comes first')
            ->addOption('in', null, InputOption::VALUE_OPTIONAL, 'One group: stories, tasks, prd, decisions, versions, documents, mockups, inception, skills, settings')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'Results per group', '5')
        ;
    }

    protected function handle(): int
    {
        $query = trim(implode(' ', (array) $this->argument('query')));
        $in = $this->option('in');
        $only = null;

        if (is_string($in) && $in !== '') {
            if (!array_key_exists($in, SearchService::GROUPS)) {
                return $this->failure('E_INVALID_INPUT', "Unknown group {$in}.", $this->exitForCode('E_INVALID_INPUT'), 'One of: '.implode(', ', array_keys(SearchService::GROUPS)).'.');
            }

            $only = [$in];
        }

        if (mb_strlen($query) < 2) {
            return $this->failure('E_INVALID_INPUT', 'Search for at least two characters.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $results = $this->search->search($query, null, max(1, min(50, (int) $this->option('limit'))), $only);

        return $this->success('search_results', [
            'query' => $results['query'],
            'total' => $results['total'],
            'groups' => array_map(static fn (array $group): array => [
                'group' => $group['key'],
                'total' => $group['total'],
                'results' => array_map(static fn (array $result): array => array_filter([
                    'title' => $result['title'],
                    'where' => $result['meta'],
                    'snippet' => $result['snippet'],
                    'url' => $result['url'],
                ], static fn (string $value): bool => $value !== ''), $group['results']),
            ], $results['groups']),
        ]);
    }
}
