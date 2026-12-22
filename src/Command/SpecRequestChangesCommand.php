<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\SpecService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\PayloadFile;
use Partitura\Support\StatusMoved;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-request-changes', description: 'Send a spec in REVIEW back to TODO with rework feedback')]
class SpecRequestChangesCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly SpecService $specs,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Feedback YAML or JSON file')
            ->addOption('skill-hooks-done', null, InputOption::VALUE_OPTIONAL, 'Skill hooks of the before phase already run, comma-separated (settings.hooks)')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');
        $spec = $this->specs->find($code);

        if ($spec === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        if (($guard = $this->guardStatus($spec, [$this->config->status('review')], 'request changes on')) !== null) {
            return $guard;
        }

        $file = $this->option('file');

        if (!is_string($file) || !is_file($file)) {
            return $this->failure('E_INVALID_INPUT', 'A valid --file path is required.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $payload = PayloadFile::parse($file);

        if ($payload === null) {
            return $this->failure('E_INVALID_INPUT', 'Invalid feedback payload.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $feedbackMarkdown = trim((string) ($payload['markdown'] ?? $payload['body'] ?? ''));

        if ($feedbackMarkdown === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Feedback markdown is empty.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Provide markdown/body in the payload: what to change, and why.'
            );
        }

        $hookContext = $this->specHookContext($code, $spec, $this->config->status('todo'))
            + ['feedback' => $feedbackMarkdown];

        if (($blocked = $this->beforeHooks('spec.changes_requested', $hookContext)) !== null) {
            return $blocked;
        }

        try {
            $this->specs->requestChanges($code, $feedbackMarkdown, [$this->config->status('review')]);
        } catch (StatusMoved $moved) {
            return $this->movedMeanwhile($moved);
        }

        $this->afterHooks('spec.changes_requested', $hookContext);

        return $this->success('request_changes_result', [
            'code' => $code,
            'status' => $this->config->status('todo'),
            'rework' => true,
        ]);
    }
}
