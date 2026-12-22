<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Boogle\BoogleException;
use Partitura\Service\BoogleService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:errors-plan', description: 'Group the errors of production the user confirmed by domain and place in the code, one triage handoff for each group', aliases: ['partitura:boogle-plan'])]
class ErrorsPlanCommand extends PartituraCommand
{
    public function __construct(
        private readonly BoogleService $errors,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('codes', null, InputOption::VALUE_OPTIONAL, 'Comma-separated error codes (#BUG12) or keys confirmed for triage')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->errorsEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Production errors are off for this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --errors=YES --errors-provider=boogle (or sentry, bugsnag, flare, datadog, rollbar, honeybadger, cloudwatch)'
            );
        }

        $raw = trim((string) $this->option('codes'));

        if ($raw === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Name the errors to plan.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Example: php bin/console partitura:errors-plan --codes=BUG12,BUG21'
            );
        }

        $codes = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $part): bool => $part !== ''));

        try {
            $plan = $this->errors->resolutionPlan($codes);
        } catch (BoogleException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            $code = str_contains($e->getMessage(), 'holds no open error') ? 'E_NOT_FOUND' : 'E_INVALID_INPUT';

            return $this->failure($code, $e->getMessage(), $this->exitForCode($code));
        }

        $this->success('errors_plan', $plan);

        return self::SUCCESS;
    }
}
