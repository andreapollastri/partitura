<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Boogle\BoogleException;
use Partitura\Service\BoogleService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:errors-resolve', description: 'Close errors in the tracker once their fix is released: every open occurrence of each one, with what fixed it (Boogle, Sentry, Bugsnag, Flare, Datadog, Rollbar, Honeybadger)', aliases: ['partitura:boogle-resolve'])]
class ErrorsResolveCommand extends PartituraCommand
{
    public function __construct(
        private readonly BoogleService $boogle,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('errors', InputArgument::REQUIRED, 'The errors, by their code or by their key, separated by commas: BUG12 or BUG12,BUG15')
            ->addOption('status', null, InputOption::VALUE_OPTIONAL, 'What they become in Boogle: FIXED or DONE. Another tracker has one way to close', 'FIXED')
            ->addOption('comment', null, InputOption::VALUE_OPTIONAL, 'The line Boogle keeps in the history of each one. Default: the spec that fixed it')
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

        $names = array_values(array_filter(array_map('trim', explode(',', (string) $this->argument('errors'))), static fn (string $name): bool => $name !== ''));

        try {
            $result = $this->boogle->resolve($names, (string) $this->option('status'), $this->option('comment'));
        } catch (BoogleException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            $code = str_contains($e->getMessage(), 'holds no open error') ? 'E_NOT_FOUND' : 'E_INVALID_INPUT';

            return $this->failure($code, $e->getMessage(), $this->exitForCode($code));
        }

        return $this->success('errors_resolve', $result);
    }
}
