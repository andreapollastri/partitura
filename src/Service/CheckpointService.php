<?php

declare(strict_types=1);

namespace Partitura\Service;

use Carbon\Carbon;
use Partitura\Service\Checkpoint\ProjectChecks;
use Partitura\Support\AtomicFile;
use Partitura\Support\ComposerFiles;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The static security scan: the taint analysis of Psalm, which follows what
 * a visitor sends until it reaches SQL, HTML, a shell, a file, or an
 * address, and a few checks of our own on what Psalm does not read
 * (`ProjectChecks`). Partitura runs it, keeps the result, and shows it
 * under Security.
 *
 * Psalm is the project's own: Partitura never installs it, never edits its
 * configuration, and leaves to it what is a false positive. The last result
 * and the trend of the scans stay in `.partitura/cache/checkpoint/` — the
 * details can quote code, so they are not committed.
 */
class CheckpointService
{
    public const PACKAGE = 'vimeo/psalm';

    /**
     * Teaches Psalm that a Request holds what a visitor sent. Without it
     * the analysis sees `$_GET` alone, and passes everything.
     */
    public const PLUGIN = 'psalm/plugin-symfony';

    public const INSTALL = [
        'composer require --dev '.self::PACKAGE.' '.self::PLUGIN,
        'vendor/bin/psalm --init',
        'vendor/bin/psalm-plugin enable '.self::PLUGIN,
    ];

    public const STATUSES = ['fail', 'warn', 'pass'];

    /**
     * How a false positive is told, in the report and on the page.
     */
    public const SILENCE = 'A false positive of Psalm is silenced next to the code, with a reason (`@psalm-suppress TaintedSql`), or all at once in its baseline (`vendor/bin/psalm --taint-analysis --set-baseline`).';

    private const HISTORY = 30;

    /**
     * The checks made of what Psalm reports as security: what each looks
     * for, and the issue types it groups, with their weight. A check that
     * finds nothing passes, so the list says what was looked at. No comma
     * in a name: `--only` splits on it.
     *
     * @var array<string, array{finds: string, types: array<string, string>}>
     */
    public const TAINTS = [
        'SQL Injection' => [
            'finds' => 'user input in a query',
            'types' => ['TaintedSql' => 'fail', 'TaintedNosql' => 'fail'],
        ],
        'Cross-Site Scripting (XSS)' => [
            'finds' => 'user input printed as HTML',
            'types' => ['TaintedHtml' => 'fail', 'TaintedHtmlAttribute' => 'fail', 'TaintedTextWithQuotes' => 'fail', 'TaintedUrlScheme' => 'fail'],
        ],
        'Command and Code Injection' => [
            'finds' => 'user input run as a command or as PHP',
            'types' => ['TaintedShell' => 'fail', 'TaintedEval' => 'fail', 'TaintedCallable' => 'fail', 'TaintedInclude' => 'fail', 'TaintedExtract' => 'fail'],
        ],
        'Path Traversal' => [
            'finds' => 'user input in the path of a file',
            'types' => ['TaintedFile' => 'fail'],
        ],
        'Server-Side Request Forgery' => [
            'finds' => 'user input in an address the server calls',
            'types' => ['TaintedSSRF' => 'fail', 'TaintedUrlPath' => 'warn', 'TaintedUrlComponent' => 'warn'],
        ],
        'Open Redirect' => [
            'finds' => 'user input in the target of a redirect',
            'types' => ['TaintedRedirect' => 'fail'],
        ],
        'Insecure Deserialization' => [
            'finds' => 'user input in unserialize()',
            'types' => ['TaintedUnserialize' => 'fail'],
        ],
        'Headers and Cookies' => [
            'finds' => 'user input in a header or a cookie, or a cookie sent without encryption',
            'types' => ['TaintedHeader' => 'fail', 'TaintedCookie' => 'fail', 'InsecureCookie' => 'warn'],
        ],
        'LDAP and XPath Injection' => [
            'finds' => 'user input in an LDAP or XPath expression',
            'types' => ['TaintedLdap' => 'fail', 'TaintedXpath' => 'fail'],
        ],
        'XML External Entities' => [
            'finds' => 'XML that may load other files',
            'types' => ['XmlExternalEntity' => 'fail'],
        ],
        'Weak Cryptography' => [
            'finds' => 'a hash, a cipher, or a random number that can be broken',
            'types' => ['WeakCipher' => 'fail', 'WeakHash' => 'warn', 'WeakRandom' => 'warn'],
        ],
        'Hardcoded Secrets' => [
            'finds' => 'a key written in the code',
            'types' => ['TaintedHardcodedSecret' => 'fail'],
        ],
        'Sensitive Data Exposure' => [
            'finds' => 'secrets or personal data in what is printed',
            'types' => ['TaintedUserSecret' => 'fail', 'TaintedSystemSecret' => 'fail', 'TaintedPii' => 'warn', 'TaintedStackTrace' => 'warn'],
        ],
        'Other Tainted Input' => [
            'finds' => 'user input anywhere else it should not reach',
            'types' => ['TaintedInput' => 'fail', 'TaintedCustom' => 'fail', 'TaintedSleep' => 'warn', 'TaintedTimingComparison' => 'warn', 'TaintedLlmPrompt' => 'warn'],
        ],
    ];

    public function __construct(
        protected ConfigService $config,
        protected ProjectChecks $project,
    ) {
    }

    /**
     * Whether the scan can run here: Psalm, and the plugin that makes its
     * answer mean something.
     */
    public function installed(): bool
    {
        return $this->missing() === [];
    }

    /**
     * The packages the scan still needs.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $files = new ComposerFiles($this->root());

        return array_values(array_filter(
            [self::PACKAGE, self::PLUGIN],
            fn (string $package): bool => $package === self::PACKAGE
                ? !is_file($this->root().'/vendor/bin/psalm')
                : $files->version($package) === null && !is_dir($this->root().'/vendor/'.$package)
        ));
    }

    /**
     * The installed version of Psalm, from the lock.
     */
    public function version(): ?string
    {
        return (new ComposerFiles($this->root()))->version(self::PACKAGE);
    }

    /**
     * Every check, by name, with its area.
     *
     * @return array<string, string>
     */
    public static function checks(): array
    {
        return array_fill_keys(array_keys(self::TAINTS), 'Code') + ProjectChecks::AREAS;
    }

    /**
     * What the scan looks at, by area.
     *
     * @return array<string, list<string>>
     */
    public static function catalogue(): array
    {
        $areas = [];

        foreach (self::checks() as $check => $area) {
            $areas[$area][] = $check;
        }

        return $areas;
    }

    /**
     * Whether the checks asked for need Psalm: ours read files only.
     *
     * @param list<string> $only
     * @param list<string> $skip
     */
    public function needsPsalm(array $only = [], array $skip = []): bool
    {
        return array_intersect($this->selected($only, $skip), array_keys(self::TAINTS)) !== [];
    }

    /**
     * Findings the project silenced the way Psalm has for it: the baseline,
     * and `@psalm-suppress` in the code.
     */
    public function suppressed(): int
    {
        $count = 0;
        $types = implode('|', array_merge(...array_map(static fn (array $taint): array => array_keys($taint['types']), array_values(self::TAINTS))));
        $config = $this->psalmConfig();
        $baseline = $config !== null && preg_match('/\berrorBaseline\s*=\s*"([^"]+)"/', $config, $match) === 1 ? $match[1] : 'psalm-baseline.xml';
        $path = $this->root().'/'.ltrim($baseline, './');

        if (is_file($path)) {
            preg_match_all('#<('.$types.')\b[^>]*>(.*?)</\1>#s', (string) file_get_contents($path), $issues);

            foreach ($issues[2] as $issue) {
                $count += max(1, substr_count($issue, '<code'));
            }
        }

        $process = new Process(['grep', '-rhoE', '--include=*.php', '@psalm-suppress .*('.$types.')', 'src'], $this->root());

        try {
            $process->setTimeout(20);
            $process->run();
            $count += preg_match_all('/\b(?:'.$types.')\b/', $process->getOutput());
        } catch (\Throwable) {
            // Without grep the baseline alone is counted.
        }

        return $count;
    }

    /**
     * Run the scan and keep the result.
     *
     * @param list<string> $only
     * @param list<string> $skip
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException
     * @throws \InvalidArgumentException when a check has no such name
     */
    public function scan(array $only = [], array $skip = []): array
    {
        $selected = $this->selected($only, $skip);
        $tainted = array_values(array_intersect($selected, array_keys(self::TAINTS)));
        $started = microtime(true);
        $checks = [];

        if ($tainted !== []) {
            if (!$this->installed()) {
                throw new \RuntimeException('The scan needs '.implode(' and ', $this->missing()).': '.implode(' && ', self::INSTALL));
            }

            $checks = array_values(array_filter(
                $this->analyse(),
                static fn (array $check): bool => in_array($check['check'], $tainted, true) || !isset(self::TAINTS[$check['check']])
            ));
        }

        $checks = array_merge($checks, $this->project->run($selected));

        $result = [
            'scanned_at' => Carbon::now()->toIso8601String(),
            'seconds' => round(microtime(true) - $started, 1),
            'version' => $tainted !== [] ? $this->version() : null,
            'partial' => $only !== [] || $skip !== [],
            'only' => $only,
            'skip' => $skip,
            'checks' => $checks,
        ];

        $this->store($result);

        return $this->summarize($result);
    }

    /**
     * The names to run. One nobody knows is refused: a scan that silently
     * ran nothing would pass.
     *
     * @param list<string> $only
     * @param list<string> $skip
     *
     * @return list<string>
     */
    protected function selected(array $only, array $skip): array
    {
        $names = array_keys(self::checks());
        $known = array_combine(array_map('strtolower', $names), $names);
        $resolve = static function (array $asked) use ($known, $names): array {
            $unknown = array_diff(array_map('strtolower', $asked), array_keys($known));

            if ($unknown !== []) {
                throw new \InvalidArgumentException('Unknown check: '.implode(', ', $unknown).'. The checks are: '.implode(', ', $names).'.');
            }

            return array_map(static fn (string $name): string => $known[strtolower($name)], $asked);
        };

        return array_values(array_diff($only === [] ? $names : array_intersect($names, $resolve($only)), $resolve($skip)));
    }

    /**
     * Run Psalm and read what it answers.
     *
     * @return list<array{check: string, status: string, message: string, details: list<array{text: string, rule: string|null}>, area: string}>
     */
    protected function analyse(): array
    {
        $php = (new PhpExecutableFinder())->find(false);
        // A weak hash is only an "info" at the usual levels of psalm.xml: asked
        // for too, or the check would pass without having looked.
        $process = new Process(array_merge($php !== false ? [$php] : [], ['vendor/bin/psalm', '--taint-analysis', '--output-format=json', '--no-progress', '--show-info=true']), $this->root());
        $process->setTimeout(600);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new \RuntimeException('Psalm was stopped after ten minutes. Run it by hand, or leave folders out in psalm.xml: vendor/bin/psalm --taint-analysis');
        }

        $checks = $this->parse($process->getOutput());

        // 2 is "issues found"; anything else without a list is a Psalm that
        // could not start: no psalm.xml, a plugin that does not load.
        if ($checks === null || !in_array($process->getExitCode(), [0, 2], true)) {
            $said = trim($process->getErrorOutput()) ?: trim($process->getOutput());
            $line = trim((string) strtok($said, "\n"));

            throw new \RuntimeException('Psalm gave no result (exit code '.$process->getExitCode().')'.($line !== '' ? ': '.mb_strimwidth($line, 0, 300, '…') : '').'. '.($this->psalmConfig() === null ? 'There is no psalm.xml: vendor/bin/psalm --init' : 'Run it by hand to see why: vendor/bin/psalm --taint-analysis'));
        }

        $checks = array_values(array_filter($checks, fn (array $check): bool => $check['status'] !== 'pass' || $this->knows($check['check'])));

        if (!$this->pluginEnabled()) {
            $checks[] = [
                'check' => 'Symfony Plugin of Psalm',
                'status' => 'warn',
                'message' => 'The plugin is installed and not enabled: Psalm does not know what a visitor sends. '.self::INSTALL[2],
                'details' => [],
                'area' => 'Code',
            ];
        }

        return $checks;
    }

    /**
     * Whether the Psalm installed here looks for what a check is about: an
     * older one does not know every issue type, and must not pass for it.
     */
    protected function knows(string $check): bool
    {
        $issues = $this->root().'/vendor/'.self::PACKAGE.'/src/Psalm/Issue/';

        foreach (array_keys(self::TAINTS[$check]['types'] ?? []) as $type) {
            if (is_file($issues.$type.'.php')) {
                return true;
            }
        }

        return !is_dir($issues);
    }

    /**
     * Psalm 7 loads the plugins Composer installed; before it they are
     * named in psalm.xml.
     */
    protected function pluginEnabled(): bool
    {
        return version_compare((string) $this->version(), '7', '>=') || str_contains((string) $this->psalmConfig(), 'SymfonyPsalmPlugin');
    }

    protected function psalmConfig(): ?string
    {
        foreach (['psalm.xml', 'psalm.xml.dist'] as $file) {
            if (is_file($this->root().'/'.$file)) {
                return (string) file_get_contents($this->root().'/'.$file);
            }
        }

        return null;
    }

    /**
     * The checks in the JSON Psalm prints, or null when there is none. Psalm
     * reports the types it could not prove in the same list: those belong
     * to the quality gate, not here.
     *
     * @return list<array{check: string, status: string, message: string, details: list<array{text: string, rule: string|null}>, area: string}>|null
     */
    public function parse(string $output): ?array
    {
        // The list opens at `[{` (or `[]`): a notice before it may carry a
        // bracket of its own.
        $start = preg_match('/\[\s*[{\]]/', $output, $match, PREG_OFFSET_CAPTURE) === 1 ? (int) $match[0][1] : false;
        $end = strrpos($output, ']');

        if ($start === false || $end === false || $end < $start) {
            return null;
        }

        $issues = json_decode(substr($output, $start, $end - $start + 1), true);

        if (!is_array($issues)) {
            return null;
        }

        $groups = [];
        $types = [];

        foreach (self::TAINTS as $check => $taint) {
            $groups[$check] = [];
            $types += array_map(static fn (string $level): array => [$check, $level], $taint['types']);
        }

        $unread = [];

        foreach ($issues as $issue) {
            $type = is_array($issue) ? (string) ($issue['type'] ?? '') : '';

            if ($type === 'ParseError') {
                $unread[] = ['text' => $this->place($issue).' — '.($issue['message'] ?? 'Syntax error'), 'rule' => $type];
            } elseif (isset($types[$type]) || str_starts_with($type, 'Tainted') || ($issue['is_security'] ?? false) === true) {
                // A type newer than this list is still a finding.
                [$check, $level] = $types[$type] ?? ['Other Tainted Input', 'fail'];
                $level = ($issue['severity'] ?? 'error') === 'info' ? 'warn' : $level;
                $groups[$check][] = ['text' => $this->describe($issue, $type), 'rule' => $type, 'level' => $level];
            }
        }

        $checks = [];

        foreach ($groups as $check => $findings) {
            $checks[] = [
                'check' => $check,
                'status' => $findings === [] ? 'pass' : (in_array('fail', array_column($findings, 'level'), true) ? 'fail' : 'warn'),
                'message' => $findings === [] ? 'Did not find '.self::TAINTS[$check]['finds'].'.' : 'Found '.self::TAINTS[$check]['finds'].': '.count($findings).(count($findings) === 1 ? ' place.' : ' places.'),
                'details' => array_map(static fn (array $finding): array => ['text' => $finding['text'], 'rule' => $finding['rule']], $findings),
                'area' => 'Code',
            ];
        }

        if ($unread !== []) {
            $checks[] = ['check' => 'Files Psalm Cannot Read', 'status' => 'warn', 'message' => 'These files do not parse, so nothing in them was followed.', 'details' => $unread, 'area' => 'Code'];
        }

        return $checks;
    }

    /**
     * Where, what, and where the input came in. The code itself is left out
     * when what was found is a secret.
     *
     * @param array<string, mixed> $issue
     */
    protected function describe(array $issue, string $type): string
    {
        $place = $this->place($issue);
        $text = $place.' — '.($issue['message'] ?? $type);
        $code = trim((string) preg_replace('/\s+/', ' ', (string) ($issue['selected_text'] ?? '')));

        if ($code !== '' && preg_match('/Secret|Pii/', $type) !== 1) {
            $text .= ': '.mb_strimwidth($code, 0, 120, '…');
        }

        foreach (is_array($issue['taint_trace'] ?? null) ? $issue['taint_trace'] : [] as $step) {
            $from = is_array($step) && is_string($step['file_name'] ?? null) ? $this->place($step) : null;

            // The first step in the code of the project: before it is the
            // stub of the framework that says "this is user input".
            if ($from !== null && !str_starts_with($from, 'vendor/')) {
                return $from === $place ? $text : $text.' (from '.$from.')';
            }
        }

        return $text;
    }

    /**
     * @param array<string, mixed> $issue
     */
    protected function place(array $issue): string
    {
        return str_replace($this->root().'/', '', (string) ($issue['file_name'] ?? '')).':'.($issue['line_from'] ?? '?');
    }

    /**
     * The last scan, with the trend, or null when none was made here.
     *
     * @return array<string, mixed>|null
     */
    public function latest(): ?array
    {
        $path = $this->latestPath();

        if (!is_file($path)) {
            return null;
        }

        $result = json_decode((string) file_get_contents($path), true);

        return is_array($result) && is_array($result['checks'] ?? null) ? $this->summarize($result) : null;
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    protected function summarize(array $result): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $areas = [];
        $findings = 0;

        foreach ($result['checks'] as $check) {
            $counts[$check['status']] = ($counts[$check['status']] ?? 0) + 1;
            $areas[$check['area']] ??= ['area' => $check['area'], 'fail' => 0, 'warn' => 0, 'pass' => 0];
            ++$areas[$check['area']][$check['status']];
            $findings += $check['status'] !== 'pass' ? max(1, count($check['details'])) : 0;
        }

        $rank = array_flip(self::STATUSES);
        $checks = $result['checks'];
        usort($checks, static fn (array $a, array $b): int => [$rank[$a['status']] ?? 9, $a['area'], $a['check']] <=> [$rank[$b['status']] ?? 9, $b['area'], $b['check']]);

        $verdict = $counts['fail'] > 0 ? 'FAIL' : ($counts['warn'] > 0 ? 'WARN' : 'PASS');

        return [
            'scanned_at' => $result['scanned_at'],
            'seconds' => $result['seconds'] ?? null,
            'version' => $result['version'] ?? null,
            'partial' => (bool) ($result['partial'] ?? false),
            'only' => $result['only'] ?? [],
            'skip' => $result['skip'] ?? [],
            'verdict' => $verdict,
            'counts' => $counts,
            'total' => count($checks),
            'findings' => $findings,
            'areas' => array_values($areas),
            'checks' => $checks,
            'history' => $this->history(),
            'suppressed' => $this->suppressed(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(): array
    {
        $path = $this->historyPath();

        if (!is_file($path)) {
            return [];
        }

        $history = json_decode((string) file_get_contents($path), true);

        return is_array($history) ? array_values(array_filter($history, 'is_array')) : [];
    }

    /**
     * The scan for the team, under `paths.security`.
     *
     * @param array<string, mixed> $summary
     *
     * @return array{path: string, relative: string}
     */
    public function writeReport(array $summary): array
    {
        $directory = rtrim((string) $this->config->setupInfo()['paths']['security'], '/');
        $path = $directory.'/checkpoint.md';

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        AtomicFile::write($path, $this->report($summary));

        return ['path' => $path, 'relative' => $this->config->relativePath($path)];
    }

    /**
     * @param array<string, mixed> $summary
     */
    public function report(array $summary): string
    {
        $lines = ['# Static security scan', ''];
        $lines[] = 'Scanned on '.substr((string) $summary['scanned_at'], 0, 16).' with '.($summary['version'] !== null ? 'Psalm '.$summary['version'].' (taint analysis) and ' : '').'the checks of Partitura. Verdict: **'.$summary['verdict'].'** — '.$summary['counts']['pass'].' passed, '.$summary['counts']['warn'].' warnings, '.$summary['counts']['fail'].' failed ('.$summary['total'].' checks).';

        if ($summary['partial']) {
            $lines[] = '';
            $lines[] = '> A partial scan'.($summary['only'] !== [] ? ': only '.implode(', ', $summary['only']) : '').($summary['skip'] !== [] ? '; skipped '.implode(', ', $summary['skip']) : '').'.';
        }

        if ($summary['suppressed'] > 0) {
            $lines[] = '';
            $lines[] = $summary['suppressed'].' finding(s) are suppressed in the Psalm baseline or with `@psalm-suppress`.';
        }

        $lines[] = '';
        $lines[] = '| Check | Area | Result | Message |';
        $lines[] = '| --- | --- | --- | --- |';

        foreach ($summary['checks'] as $check) {
            $lines[] = '| '.$check['check'].' | '.$check['area'].' | '.strtoupper($check['status']).' | '.str_replace(['|', "\n"], ['\\|', ' '], $check['message']).' |';
        }

        foreach ($summary['checks'] as $check) {
            if ($check['status'] === 'pass' || $check['details'] === []) {
                continue;
            }

            $lines[] = '';
            $lines[] = '## '.strtoupper($check['status']).' — '.$check['check'];
            $lines[] = '';
            $lines[] = $check['message'];
            $lines[] = '';

            foreach ($check['details'] as $detail) {
                $lines[] = '- '.$detail['text'].(($detail['rule'] ?? null) !== null ? ' `['.$detail['rule'].']`' : '');
            }
        }

        $lines[] = '';
        $lines[] = self::SILENCE;

        return implode("\n", $lines)."\n";
    }

    protected function root(): string
    {
        return rtrim($this->config->projectRoot(), '/');
    }

    protected function directory(): string
    {
        return $this->config->absolutePath('.partitura/cache/checkpoint');
    }

    protected function latestPath(): string
    {
        return $this->directory().'/latest.json';
    }

    protected function historyPath(): string
    {
        return $this->directory().'/history.json';
    }

    /**
     * @param array<string, mixed> $result
     */
    protected function store(array $result): void
    {
        $directory = $this->directory();

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        if (!is_file(dirname($directory).'/.gitignore')) {
            file_put_contents(dirname($directory).'/.gitignore', "*\n");
        }

        AtomicFile::write($this->latestPath(), (string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        $counts = array_fill_keys(self::STATUSES, 0);

        foreach ($result['checks'] as $check) {
            ++$counts[$check['status']];
        }

        $history = $this->history();
        $history[] = ['scanned_at' => $result['scanned_at'], 'partial' => $result['partial']] + $counts;

        AtomicFile::write($this->historyPath(), (string) json_encode(array_slice($history, -self::HISTORY), JSON_UNESCAPED_SLASHES));
    }
}
