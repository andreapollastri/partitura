<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\PlanService;
use Partitura\Service\SpecService;
use Partitura\Service\ValidationService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\PayloadFile;
use Partitura\Support\StoryBody;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:spec-plan', description: 'Save implementation plan and move spec to PLANNED')]
class SpecPlanCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly PlanService $plans,
        private readonly SpecService $specs,
        private readonly ValidationService $validation,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code')
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Plan payload YAML or JSON file')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Plan even with open questions on the story')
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

        $replannable = [$this->config->status('todo'), $this->config->status('planned'), $this->config->status('in_progress')];

        if (($guard = $this->guardStatus($spec, $replannable, 'plan')) !== null) {
            return $guard;
        }

        $open = StoryBody::openQuestions((string) ($spec['body'] ?? ''));

        if ($open !== [] && !(bool) $this->option('force')) {
            return $this->failure(
                'E_PRECONDITION',
                "Spec {$code} has open questions: ".implode(', ', array_column($open, 'id')).'.',
                $this->exitForCode('E_PRECONDITION'),
                "A plan built on a guess is rework. Ask them, then record each answer: php bin/console partitura:spec-answer {$code} {Q-id} --answer=\"…\". --force plans around them.",
                ['open_questions' => $open]
            );
        }

        $file = $this->option('file');

        if (!is_string($file) || !is_file($file)) {
            return $this->failure('E_INVALID_INPUT', 'A valid --file path is required.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $payload = PayloadFile::parse($file);

        if ($payload === null) {
            return $this->failure('E_INVALID_INPUT', 'Invalid plan payload.', $this->exitForCode('E_INVALID_INPUT'));
        }

        $result = $this->validation->validatePlanPayload($code, $payload);

        if (!$result['ok']) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Plan payload failed validation.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Fix the findings and retry.',
                ['findings' => $result['findings']]
            );
        }

        $hookContext = $this->specHookContext($code, $spec, $this->config->status('planned'))
            + ['tasks' => count($payload['tasks'] ?? [])];

        if (($blocked = $this->beforeHooks('spec.planned', $hookContext)) !== null) {
            return $blocked;
        }

        $this->plans->save($code, $payload);
        $this->afterHooks('spec.planned', $hookContext);

        return $this->success('plan_result', [
            'code' => $code,
            'path' => $this->plans->path($code),
            'task_count' => count($payload['tasks'] ?? []),
        ]);
    }
}
