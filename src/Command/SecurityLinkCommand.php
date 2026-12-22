<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Partitura\Support\SpecCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:security-link', description: 'Record what was decided about security findings — the spec that fixes them, or why they are waived or false positives — and tell the scanner')]
class SecurityLinkCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('issues', InputArgument::REQUIRED, 'The findings, by id, separated by commas — numbers in Aikido, UUIDs in Hackly')
            ->addOption('spec', null, InputOption::VALUE_OPTIONAL, 'The spec of the backlog that fixes them, e.g. US-012')
            ->addOption('waive', null, InputOption::VALUE_NONE, 'Accept the findings as they are instead of fixing them')
            ->addOption('false-positive', null, InputOption::VALUE_NONE, 'The findings are not real — with --reason')
            ->addOption('reason', null, InputOption::VALUE_OPTIONAL, 'Why they are accepted or not real — required with --waive and --false-positive')
            ->addOption('forget', null, InputOption::VALUE_NONE, 'Drop what was decided about them')
            ->addOption('local', null, InputOption::VALUE_NONE, 'Keep the decision here and do not tell the scanner')
        ;
    }

    protected function handle(): int
    {
        if (($off = $this->scannerOff($this->security)) !== null) {
            return $off;
        }

        $spec = trim((string) $this->option('spec'));
        $waive = (bool) $this->option('waive');
        $falsePositive = (bool) $this->option('false-positive');
        $chosen = count(array_filter([$spec !== '', $waive || $falsePositive, (bool) $this->option('forget')]));

        if ($chosen !== 1) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Say one thing about the findings: --spec=US-XXX, --waive --reason="…", --false-positive --reason="…", or --forget.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        if ($spec !== '' && !SpecCode::isValid($spec)) {
            return $this->failure('E_INVALID_INPUT', "Invalid spec code: {$spec}.", $this->exitForCode('E_INVALID_INPUT'));
        }

        $ids = [(string) $this->argument('issues')];
        $push = !(bool) $this->option('local');

        try {
            $result = match (true) {
                $spec !== '' => $this->security->link($ids, $spec, $push),
                $waive || $falsePositive => $this->security->waive($ids, (string) $this->option('reason'), $push, $falsePositive),
                default => $this->security->forget($ids, $push),
            };
        } catch (\Throwable $e) {
            return $this->failed($this->security, $e);
        }

        $kept = array_values(array_filter($result['told'], static fn (array $told): bool => ($told['kept'] ?? false) === true));

        if ($kept !== []) {
            return $this->failure(
                'E_CONNECTOR',
                $this->security->label().' did not take back the decision on '.implode(', ', array_column($kept, 'id')).': '.$kept[0]['error'],
                $this->exitForCode('E_CONNECTOR'),
                'The decision is kept, so the project and '.$this->security->label().' say the same. Run the command again, or with --local to drop it here only.',
                $result
            );
        }

        $refused = array_values(array_filter($result['told'], static fn (array $told): bool => !$told['sent']));

        return $this->success('security_link', $result + [
            'hint' => $refused !== [] ? $refused[0]['error'].' '.($refused[0]['hint'] ?? '') : null,
        ]);
    }
}
