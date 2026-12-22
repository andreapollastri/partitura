<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SpecService;
use Partitura\Service\TestDatabaseService;
use Partitura\Service\VerifyService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Runs the tests of one story and says, criterion by criterion, what is
 * proven: `pest --group=US-XXX --log-junit`, each test matched to the
 * `AC-n` its name carries; benchmarks and manual checks by their evidence
 * file. The report is what `spec-review` reads.
 */
#[AsCommand(name: 'partitura:verify', description: 'Prove a story against its acceptance criteria')]
class VerifyCommand extends PartituraCommand
{
    public function __construct(
        private readonly VerifyService $verify,
        private readonly SpecService $specs,
        private readonly TestDatabaseService $database,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Spec code, e.g. US-001')
            ->addOption('junit', null, InputOption::VALUE_OPTIONAL, 'Read this JUnit report (from CI) instead of running the tests')
            ->addOption('timeout', null, InputOption::VALUE_OPTIONAL, 'Seconds the test run may take; 0 for no limit', '900')
            ->addOption('shared-database', null, InputOption::VALUE_NONE, 'Run the tests even though they would empty the development database')
        ;
    }

    protected function handle(): int
    {
        $code = (string) $this->argument('code');

        if ($this->specs->find($code) === null) {
            return $this->failure('E_NOT_FOUND', "Spec {$code} not found.", $this->exitForCode('E_NOT_FOUND'));
        }

        $junit = $this->option('junit');

        if (is_string($junit) && $junit !== '' && !is_file($junit)) {
            return $this->failure('E_INVALID_INPUT', "No JUnit report at {$junit}.", $this->exitForCode('E_INVALID_INPUT'));
        }

        // A story is verified many times a day, often by an agent: a run that
        // empties the database somebody works on is refused before it starts.
        $danger = ($junit === null || $junit === '') && $this->verify->runsDefaultCommand() && !(bool) $this->option('shared-database')
            ? $this->database->danger()
            : null;

        if ($danger !== null) {
            return $this->failure(
                'E_PRECONDITION',
                $danger['message'],
                $this->exitForCode('E_PRECONDITION'),
                $danger['hint'].' --shared-database runs them anyway: only with the yes of whoever works on that database.',
                ['test_database' => ['database' => $danger['database'], 'resets' => $danger['resets']]]
            );
        }

        $report = $this->verify->verify($code, is_string($junit) && $junit !== '' ? $junit : null, max(0, (int) $this->option('timeout')));

        $data = [
            'code' => $code,
            'verified' => $report['verified'],
            'counts' => $report['counts'],
            'criteria' => array_map(static fn (array $row): array => array_filter([
                'key' => $row['key'],
                'verify' => $row['verify'],
                'result' => $row['result'],
                'tests' => array_map(static fn (array $test): string => $test['name'].' — '.$test['status'], $row['tests']),
                'evidence' => $row['evidence'],
            ], static fn (mixed $value): bool => $value !== null && $value !== []), $report['criteria']),
            'tests_without_criterion' => count($report['tests_without_criterion']),
            'report' => $this->verify->directory($code).'/verify.md',
        ];

        if ($report['counts']['criteria'] === 0) {
            return $this->failure(
                'E_PRECONDITION',
                "Spec {$code} has no acceptance criteria to verify.",
                $this->exitForCode('E_PRECONDITION'),
                'Write them under **Acceptance Criteria** as numbered EARS lines (/mate-partitura-spec).',
                $data
            );
        }

        if (!$report['verified']) {
            $hints = [];

            if (($report['run']['timed_out'] ?? false) === true) {
                $hints[] = 'The test run was stopped at the timeout: pass --timeout= with more seconds (0 for no limit).';
            } elseif ($report['counts']['tests'] === 0 && is_array($report['run'] ?? null) && ($report['run']['exit_code'] ?? 0) !== 0) {
                // No report at all: the runner did not start, or crashed. Its last lines say why.
                $hints[] = 'The test command wrote no report (exit '.$report['run']['exit_code'].'): '.trim((string) preg_replace('/\s+/', ' ', mb_substr((string) ($report['run']['output_tail'] ?? ''), -400)));
            }

            if ($report['counts']['tests'] === 0) {
                $hints[] = "No test ran in the group {$code}: tag the story's tests ->group('{$code}') and name each after its criterion, it('AC-1 …').";
            }

            if ($report['counts']['untested'] > 0) {
                $hints[] = 'Every verify: test criterion needs a test whose name carries its id — or, when its test runs outside this suite (the frontend repository, a browser run), its evidence: '.$this->verify->directory($code).'/AC-n.md (the command, where it ran, the result).';
            }

            if ($report['counts']['missing'] > 0) {
                $hints[] = 'A benchmark or manual criterion needs its evidence: '.$this->verify->directory($code).'/AC-n.md (what was measured or checked, by whom, when, the result).';
            }

            if ($report['counts']['tests_failing'] > 0) {
                $hints[] = $report['counts']['tests_failing'].' test(s) of the story fail.';
            }

            return $this->failure(
                'E_PRECONDITION',
                "Spec {$code} is not verified.",
                $this->exitForCode('E_PRECONDITION'),
                implode(' ', $hints),
                $data
            );
        }

        return $this->success('verify_result', $data);
    }
}
