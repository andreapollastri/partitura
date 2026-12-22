<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Boogle\BoogleException;
use Partitura\Service\BoogleService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SpecCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:errors-link', description: 'Record what was decided about errors of production: the spec that fixes them, or why they are left as they are', aliases: ['partitura:boogle-link'])]
class ErrorsLinkCommand extends PartituraCommand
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
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'The spec of the backlog that fixes them, e.g. US-012')
            ->addOption('ignore', null, InputOption::VALUE_NONE, 'Leave the errors as they are instead of fixing them')
            ->addOption('reason', null, InputOption::VALUE_OPTIONAL, 'Why they are left as they are — required with --ignore')
            ->addOption('forget', null, InputOption::VALUE_NONE, 'Drop what was decided about them')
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
        $spec = trim((string) $this->option('spec'));
        $chosen = count(array_filter([$spec !== '', (bool) $this->option('ignore'), (bool) $this->option('forget')]));

        if ($chosen !== 1) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Say one thing about the errors: --spec=US-XXX, --ignore --reason="…", or --forget.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        if ($spec !== '' && !SpecCode::isValid($spec)) {
            return $this->failure('E_INVALID_INPUT', "Invalid spec code: {$spec}.", $this->exitForCode('E_INVALID_INPUT'));
        }

        try {
            $result = match (true) {
                $spec !== '' => $this->boogle->link($names, $spec),
                (bool) $this->option('ignore') => $this->boogle->ignore($names, (string) $this->option('reason')),
                default => $this->boogle->forget($names),
            };
        } catch (BoogleException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            $missing = str_starts_with($e->getMessage(), 'No spec') || str_contains($e->getMessage(), 'holds no open error');
            $code = $missing ? 'E_NOT_FOUND' : 'E_INVALID_INPUT';

            return $this->failure($code, $e->getMessage(), $this->exitForCode($code));
        }

        return $this->success('errors_link', $result);
    }
}
