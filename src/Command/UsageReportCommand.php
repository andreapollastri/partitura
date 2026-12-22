<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\UsageService;
use Partitura\Support\AtomicFile;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:usage-report', description: 'Query and summarize Lucille usage ledger (tokens, time, schedule)')]
class UsageReportCommand extends PartituraCommand
{
    public function __construct(
        private readonly UsageService $usage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('format', null, InputOption::VALUE_OPTIONAL, 'json|md|human', 'json')
            ->addOption('output', null, InputOption::VALUE_OPTIONAL, 'Write Markdown report to this path')
            ->addOption('category', null, InputOption::VALUE_OPTIONAL, 'Filter by category')
            ->addOption('user', null, InputOption::VALUE_OPTIONAL, 'Filter by user substring')
            ->addOption('skill', null, InputOption::VALUE_OPTIONAL, 'Filter by skill substring')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'Filter by US-XXX')
            ->addOption('from', null, InputOption::VALUE_OPTIONAL, 'Start date YYYY-MM-DD or ISO')
            ->addOption('to', null, InputOption::VALUE_OPTIONAL, 'End date YYYY-MM-DD or ISO')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'Limit to the last N matching entries')
            ->addOption('insights', null, InputOption::VALUE_NONE, 'Include Lucille insights (top categories, hot specs, deadline drift)')
        ;
    }

    protected function handle(): int
    {
        try {
            $filters = $this->filters();
            $format = strtolower((string) $this->option('format'));
            $markdown = $this->usage->reportMarkdown($filters);
            $summary = $this->usage->summary($filters);
            $insights = (bool) $this->option('insights') ? $this->usage->insights($filters) : null;

            if ($output = $this->option('output')) {
                AtomicFile::write((string) $output, $markdown);
            }

            if ($format === 'md') {
                $this->line($markdown);

                return self::SUCCESS;
            }

            if ($format === 'human') {
                $this->table(['Metric', 'Value'], [
                    ['Entries', (string) $summary['entry_count']],
                    ['Tokens', (string) $summary['total_tokens']],
                    ['Minutes', (string) $summary['total_minutes']],
                    ['Hours', (string) $summary['total_hours']],
                    ['Avg min/entry', (string) $summary['avg_minutes_per_entry']],
                ]);

                if ($insights !== null && ($insights['top_categories'] ?? []) !== []) {
                    $this->newLine();
                    $this->table(
                        ['Category', 'Minutes', 'Share %', 'Tokens'],
                        array_map(
                            static fn (array $row): array => [
                                (string) $row['category'],
                                (string) $row['minutes'],
                                (string) $row['share_minutes'],
                                (string) $row['tokens'],
                            ],
                            $insights['top_categories']
                        )
                    );
                }

                return self::SUCCESS;
            }

            return $this->success('usage_report', [
                'summary' => $summary,
                'schedule' => $this->usage->schedule(),
                'gantt' => $this->usage->gantt(),
                'entries' => $this->usage->query($filters),
                'insights' => $insights,
                'markdown' => $markdown,
                'output' => $this->option('output'),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(): array
    {
        $limit = $this->option('limit');

        return array_filter([
            'category' => $this->option('category'),
            'user' => $this->option('user'),
            'skill' => $this->option('skill'),
            'spec' => $this->option('spec'),
            'from' => $this->option('from'),
            'to' => $this->option('to'),
            'limit' => is_numeric($limit) ? (int) $limit : null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
