<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Boogle\BoogleException;
use Partitura\Service\BoogleService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:errors-list', description: 'Download the open errors of production from the tracker of the project, one entry for each bug, with what was decided about it', aliases: ['partitura:boogle-errors'])]
class ErrorsListCommand extends PartituraCommand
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
            ->addOption('new', null, InputOption::VALUE_NONE, 'Only the errors nobody decided about, and the ones that came back after a fix')
            ->addOption('kind', null, InputOption::VALUE_OPTIONAL, 'One kind: error (thrown by the code) or outage (found by the uptime monitor)')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'List at most this many, the ones thrown the most first')
            ->addOption('report', null, InputOption::VALUE_NONE, 'Write the errors to {paths.support')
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

        try {
            // One download: the report is about every error, the list
            // about the ones that were asked for.
            $all = $this->boogle->errors();
            $errors = $this->boogle->errors([
                'new' => (bool) $this->option('new'),
                'kind' => $this->option('kind'),
                'limit' => is_numeric($this->option('limit')) ? (int) $this->option('limit') : null,
            ], false);
        } catch (BoogleException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            return $this->failure('E_INVALID_INPUT', $e->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        $errors['report'] = $this->option('report') ? $this->boogle->writeReport($all)['relative'] : null;

        // What is read here is read by an agent: the list of every time an
        // error was thrown, and the days of the chart, are left to the page.
        unset($errors['days']);

        foreach ($errors['errors'] as $index => $error) {
            unset($errors['errors'][$index]['occurrences']);

            $errors['errors'][$index]['codes'] = array_slice($error['codes'], 0, 5);
        }

        return $this->success('errors_list', $errors);
    }
}
