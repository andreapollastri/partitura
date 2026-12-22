<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Aikido\AikidoException;
use Partitura\Service\AikidoService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SpecCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:aikido-link', description: 'Record what was decided about findings of Aikido — the spec that fixes them, or why they are waived — and tell Aikido')]
class AikidoLinkCommand extends PartituraCommand
{
    public function __construct(
        private readonly AikidoService $aikido,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('issues', InputArgument::REQUIRED, 'The findings, by their number in Aikido, separated by commas: 24 or 24,31')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'The spec of the backlog that fixes them, e.g. US-012')
            ->addOption('waive', null, InputOption::VALUE_NONE, 'Accept the findings as they are instead of fixing them')
            ->addOption('reason', null, InputOption::VALUE_OPTIONAL, 'Why they are accepted — required with --waive')
            ->addOption('forget', null, InputOption::VALUE_NONE, 'Drop what was decided about them')
            ->addOption('local', null, InputOption::VALUE_NONE, 'Keep the decision here and do not tell Aikido')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->aikidoEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Aikido is off for this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --aikido=YES'
            );
        }

        $ids = [];

        foreach (explode(',', (string) $this->argument('issues')) as $id) {
            $id = trim($id);

            if ($id === '') {
                continue;
            }

            if (!ctype_digit($id)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "“{$id}” is not a finding: a finding is named by its number in Aikido, such as 24.",
                    $this->exitForCode('E_INVALID_INPUT')
                );
            }

            $ids[] = (int) $id;
        }

        $spec = trim((string) $this->option('spec'));
        $chosen = count(array_filter([$spec !== '', (bool) $this->option('waive'), (bool) $this->option('forget')]));

        if ($chosen !== 1) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Say one thing about the findings: --spec=US-XXX, --waive --reason="…", or --forget.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        if ($spec !== '' && !SpecCode::isValid($spec)) {
            return $this->failure('E_INVALID_INPUT', "Invalid spec code: {$spec}.", $this->exitForCode('E_INVALID_INPUT'));
        }

        try {
            $push = !(bool) $this->option('local');

            $result = match (true) {
                $spec !== '' => $this->aikido->link($ids, $spec, $push),
                (bool) $this->option('waive') => $this->aikido->waive($ids, (string) $this->option('reason'), $push),
                default => $this->aikido->forget($ids, $push),
            };
        } catch (AikidoException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            $missing = str_starts_with($e->getMessage(), 'No spec') || str_starts_with($e->getMessage(), 'Aikido reports no open finding');
            $code = $missing ? 'E_NOT_FOUND' : 'E_INVALID_INPUT';

            return $this->failure($code, $e->getMessage(), $this->exitForCode($code));
        }

        // A waiver Aikido would not take back stays: say so with the code of a failure.
        $kept = array_values(array_filter($result['aikido'], static fn (array $told): bool => ($told['kept'] ?? false) === true));

        if ($kept !== []) {
            return $this->failure(
                'E_CONNECTOR',
                'Aikido did not take back the waiver of #'.implode(', #', array_column($kept, 'id')).': '.$kept[0]['error'],
                $this->exitForCode('E_CONNECTOR'),
                'The decision is kept, so the project and Aikido say the same. Run the command again, or with --local to drop it here only.',
                $result
            );
        }

        $refused = array_values(array_filter($result['aikido'], static fn (array $told): bool => !$told['sent']));

        return $this->success('aikido_link', $result + [
            'hint' => $refused !== [] ? $refused[0]['error'].' '.($refused[0]['hint'] ?? '') : null,
        ]);
    }
}
