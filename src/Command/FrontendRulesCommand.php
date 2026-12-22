<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\FrontendService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:frontend-rules', description: 'List the agent rules of the frontend repository (AGENTS.md, CLAUDE.md, Cursor, Copilot, …) that govern some files or the target projects')]
class FrontendRulesCommand extends PartituraCommand
{
    public function __construct(
        private readonly FrontendService $frontend,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('file', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'File about to be written, relative to the frontend root (repeat, or comma-separated)')
            ->addOption('project', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Target project instead of the configured ones, when no --file is given')
            ->addOption('path', null, InputOption::VALUE_OPTIONAL, 'Read this absolute path instead of the configured frontend repo')
        ;
    }

    protected function handle(): int
    {
        $path = $this->option('path');
        $files = $this->values('file');
        $projects = $this->values('project');

        $rules = $this->frontend->rules(
            $files,
            $projects === [] ? null : $projects,
            is_string($path) && trim($path) !== '' ? trim($path) : null,
        );

        if (($rules['ok'] ?? false) !== true) {
            return $this->failure(
                $files !== [] && isset($rules['path']) ? 'E_INVALID_INPUT' : 'E_PRECONDITION',
                (string) ($rules['error'] ?? 'Frontend repository not readable.'),
                $files !== [] && isset($rules['path']) ? $this->exitForCode('E_INVALID_INPUT') : $this->exitForCode('E_PRECONDITION'),
                is_array($rules['errors'] ?? null) ? implode(' ', $rules['errors']) : null
            );
        }

        return $this->success('frontend-rules', $rules);
    }

    /**
     * @return list<string>
     */
    protected function values(string $option): array
    {
        $values = [];

        foreach ((array) $this->option($option) as $value) {
            foreach (explode(',', (string) $value) as $part) {
                if (trim($part) !== '') {
                    $values[] = trim($part);
                }
            }
        }

        return array_values(array_unique($values));
    }
}
