<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SpecService;
use Partitura\Service\ValidationService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\PayloadFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-add', description: 'Create or extend the backlog with specs')]
class SpecAddCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly SpecService $specs,
        private readonly ValidationService $validation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'YAML or JSON file with specs payload')
            ->addOption('skill-hooks-done', null, InputOption::VALUE_OPTIONAL, 'Skill hooks of the before phase already run, comma-separated (settings.hooks)')
        ;
    }

    protected function handle(): int
    {
        $file = $this->option('file');

        if (!is_string($file) || !is_file($file)) {
            return $this->failure('E_INVALID_INPUT', 'A valid --file path is required.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $payload = PayloadFile::parse($file);

        if ($payload === null) {
            return $this->failure('E_INVALID_INPUT', 'Invalid specs payload.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $result = $this->validation->validateSpecPayload($payload);

        if (!$result['ok']) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Specs payload failed validation.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Fix the findings and retry.',
                ['findings' => $result['findings']]
            );
        }

        $hookContext = ['specs' => array_values(array_map(
            static fn (mixed $spec): string => is_array($spec) ? (string) ($spec['code'] ?? '') : '',
            $payload['specs']
        ))];

        if (($blocked = $this->beforeHooks('spec.added', $hookContext)) !== null) {
            return $blocked;
        }

        $this->specs->add($payload['specs']);
        $this->afterHooks('spec.added', $hookContext);

        return $this->success('spec_add_result', [
            'added' => count($payload['specs']),
            'summary' => $this->specs->overview()['summary'],
        ]);
    }
}
