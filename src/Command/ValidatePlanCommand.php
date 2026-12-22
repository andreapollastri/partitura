<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ValidationService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\PayloadFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:validate-plan', description: 'Validate a generated plan payload without changing spec status')]
class ValidatePlanCommand extends PartituraCommand
{
    public function __construct(
        private readonly ValidationService $validation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Plan payload file')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');
        $file = $this->option('file');

        if (!is_string($file) || !is_file($file)) {
            return $this->failure('E_INVALID_INPUT', 'A valid --file path is required.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $payload = PayloadFile::parse($file);

        if ($payload === null) {
            return $this->failure('E_INVALID_INPUT', 'Invalid plan payload.', $this->exitForCode('E_INVALID_INPUT'));
        }

        return $this->validationResult($this->validation->validatePlanPayload($code, $payload));
    }
}
