<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\PrdService;
use Partitura\Service\ValidationService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:validate-prd', description: 'Validate PRD structure')]
class ValidatePrdCommand extends PartituraCommand
{
    public function __construct(
        private readonly PrdService $prd,
        private readonly ValidationService $validation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Optional PRD file to validate instead of the configured path')
        ;
    }

    protected function handle(): int
    {
        $content = null;

        if ($file = $this->option('file')) {
            if (!is_file($file)) {
                return $this->failure('E_NOT_FOUND', "PRD file not found: {$file}", $this->exitForCode('E_NOT_FOUND'));
            }

            $content = file_get_contents($file) ?: '';
        } elseif (!$this->prd->exists()) {
            return $this->failure('E_PRECONDITION', 'PRD file does not exist.', $this->exitForCode('E_PRECONDITION'), 'Run mate-partitura-inception or partitura:prd-write first.');
        }

        return $this->validationResult($this->validation->validatePrd($content));
    }
}
