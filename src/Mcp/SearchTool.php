<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\Result\CallToolResult;
use Partitura\Service\SearchService;

class SearchTool extends Tool
{
    public function __construct(protected SearchService $search)
    {
    }

    public function name(): string
    {
        return 'search';
    }

    public function description(): string
    {
        return 'Search everything Partitura keeps: stories, plan tasks, PRD sections, decisions, versions, documents under .partitura/docs and research, mockups, inception, skills, settings. Every word must be found; a code (US-012, TASK-03, FR-004) comes first.';
    }

    public function properties(): array
    {
        return [
            'query' => ['type' => 'string', 'description' => 'Words to find, or a code such as US-012, TASK-03, FR-004'],
            'in' => ['type' => 'string', 'description' => 'Only one group: '.implode(', ', array_keys(SearchService::GROUPS))],
        ];
    }

    public function required(): array
    {
        return ['query'];
    }

    public function handler(): callable
    {
        return function (string $query, ?string $in = null): CallToolResult {
            $query = trim($query);

            if (mb_strlen($query) < 2) {
                return $this->error('Search for at least two characters.');
            }

            $only = $in !== null && array_key_exists($in, SearchService::GROUPS) ? [$in] : null;
            $results = $this->search->search($query, null, 5, $only);

            return $this->json([
                'query' => $results['query'],
                'total' => $results['total'],
                'groups' => array_map(static fn (array $group): array => [
                    'group' => $group['key'],
                    'total' => $group['total'],
                    'results' => array_map(static fn (array $result): array => [
                        'title' => $result['title'],
                        'where' => $result['meta'],
                        'snippet' => $result['snippet'],
                    ], $group['results']),
                ], $results['groups']),
            ]);
        };
    }
}
