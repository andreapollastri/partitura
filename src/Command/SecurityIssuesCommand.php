<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:security-issues', description: 'Download the open security findings of this repository from Aikido or Hackly, with what was decided about each')]
class SecurityIssuesCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('severity', null, InputOption::VALUE_OPTIONAL, 'Lowest severity to list: critical (Aikido), high, medium, or low')
            ->addOption('type', null, InputOption::VALUE_OPTIONAL, 'One kind of finding, as the scanner names it')
            ->addOption('new', null, InputOption::VALUE_NONE, 'Only the findings nobody decided about')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'List at most this many, the most severe first')
            ->addOption('detail', null, InputOption::VALUE_OPTIONAL, 'One finding as a brief and a fix prompt, by its id')
            ->addOption('report', null, InputOption::VALUE_NONE, 'Write the findings to the security folder of the docs, as security-report.md')
            ->addOption('gate', null, InputOption::VALUE_NONE, 'Exit 1 when the verdict of the gate is FAIL')
        ;
    }

    protected function handle(): int
    {
        if (($off = $this->scannerOff($this->security)) !== null) {
            return $off;
        }

        try {
            $detail = trim((string) $this->option('detail'));

            if ($detail !== '') {
                return $this->success('security_detail', $this->security->detail($detail));
            }

            $all = $this->security->findings();
            $findings = $this->security->findings([
                'severity' => $this->option('severity'),
                'type' => $this->option('type'),
                'new' => (bool) $this->option('new'),
                'limit' => is_numeric($this->option('limit')) ? (int) $this->option('limit') : null,
            ], false);
            $findings['report'] = $this->option('report') ? $this->security->writeReport($all)['relative'] : null;
        } catch (\Throwable $e) {
            return $this->failed($this->security, $e);
        }

        $this->success('security_issues', $findings);

        return $this->option('gate') && $findings['gate']['verdict'] === 'FAIL' ? self::FAILURE : self::SUCCESS;
    }
}
