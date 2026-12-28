<?php

declare(strict_types=1);

namespace Partitura\Service;

use Composer\InstalledVersions;
use Partitura\Support\App;
use Partitura\Support\AtomicFile;
use Partitura\Support\ComposerFiles;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

class CodeQualityService
{
    public const MIN_PHPSTAN_LEVEL = 5;

    public const PHPSTAN_PACKAGE = 'phpstan/phpstan';

    public const CS_FIXER_PACKAGE = 'friendsofphp/php-cs-fixer';

    /**
     * What teaches PHPStan the container of Symfony, and the entities.
     */
    public const PHPSTAN_SYMFONY_PACKAGE = 'phpstan/phpstan-symfony';

    public const PHPSTAN_DOCTRINE_PACKAGE = 'phpstan/phpstan-doctrine';

    /**
     * The constraints Composer is asked for. Each spans the majors a
     * project may already hold and the current ones: Composer picks the
     * newest the project can take, so no table of versions is kept here.
     *
     * @var array<string, string>
     */
    public const PACKAGE_CONSTRAINTS = [
        self::CS_FIXER_PACKAGE => '^3.64',
        self::PHPSTAN_PACKAGE => '^1.12|^2.0',
        self::PHPSTAN_SYMFONY_PACKAGE => '^1.4|^2.0',
        self::PHPSTAN_DOCTRINE_PACKAGE => '^1.5|^2.0',
    ];

    /**
     * The Composer scripts offered beside the gate, added only when the
     * project has none of that name.
     *
     * @var array<string, string>
     */
    public const SCRIPTS = [
        'lint' => 'php-cs-fixer fix',
        'lint:check' => 'php-cs-fixer fix --dry-run --diff',
        'analyse' => 'phpstan analyse --memory-limit=1G',
    ];

    /**
     * The files each tool reads, in the order it looks for them. The last
     * is the one Partitura writes: where the recipes of Flex put theirs, so
     * that a project never ends up with two.
     */
    public const CS_FIXER_FILES = ['.php-cs-fixer.php', '.php-cs-fixer.dist.php'];

    public const PHPSTAN_FILES = ['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'];

    public const BASELINE_FILE = 'phpstan-baseline.neon';

    /**
     * PHP-CS-Fixer is handed this many paths per run: a command line stays well
     * under the 32 KB Windows allows.
     */
    protected const CS_FIXER_BATCH = 100;

    public function __construct(
        protected ConfigService $config,
        protected GitService $git,
    ) {
    }

    /**
     * Scaffold the gate: `phpstan.dist.neon`, `.php-cs-fixer.dist.php`, and
     * the dev packages. With Composer the packages and the scripts go through
     * `composer require --dev` and `composer config`, which keep the
     * formatting of `composer.json`; without it they are written into the
     * file, for the next `composer update`.
     *
     * @return array<string, mixed>
     */
    public function install(bool $force = false, bool $runComposer = true): array
    {
        $scaffold = $this->scaffold($force);
        $missing = $this->missingPackages();
        $binary = $runComposer ? $this->composerBinary() : null;

        if ($binary !== null) {
            $packages = $this->requirePackages($binary, $missing);
            $scripts = $this->addScripts($binary);
            $declared = ['merged' => false, 'scripts' => $scripts, 'require_dev' => []];
        } else {
            $declared = $this->declareInManifest($missing);
            $packages = [
                'installed' => false,
                'present' => $missing === [],
                'output' => null,
                'error' => $runComposer && $missing !== []
                    ? 'Composer binary not found: '.implode(' and ', $missing).' are declared in composer.json. Run: composer update '.implode(' ', $missing)
                    : null,
            ];
        }

        return [
            'ok' => true,
            'written' => $scaffold['written'],
            'skipped' => $scaffold['skipped'],
            'composer' => $declared,
            'packages' => $packages,
            'min_phpstan_level' => self::MIN_PHPSTAN_LEVEL,
        ];
    }

    /**
     * The two config files of the gate, written when missing (or always
     * with `$force`). `composer.json` is not touched: an upgrade calls this.
     *
     * @return array{written: list<string>, skipped: list<string>}
     */
    public function scaffold(bool $force = false): array
    {
        $written = [];
        $skipped = [];

        foreach ([
            'phpstan.dist.neon' => [self::PHPSTAN_FILES, fn (): string => $this->phpstanStub()],
            '.php-cs-fixer.dist.php' => [self::CS_FIXER_FILES, fn (): string => (string) file_get_contents($this->stubPath('.php-cs-fixer.dist.php'))],
        ] as $target => [$accepted, $content]) {
            $found = $this->firstFile($accepted);

            // Under another of its names the config is the project's own:
            // a second one beside it would only confuse the tool.
            if ($found !== null && (!$force || $found !== $target)) {
                $skipped[] = $found;

                continue;
            }

            AtomicFile::write(App::path($target), $content());
            $written[] = $target;
        }

        return ['written' => $written, 'skipped' => $skipped];
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $composer = $this->readComposerManifest();
        $phpstanLevel = $this->detectPHPStanLevel();

        return [
            'cs_fixer_config' => $this->firstFile(self::CS_FIXER_FILES) !== null,
            'phpstan_config' => $this->firstFile(self::PHPSTAN_FILES) !== null,
            'phpstan_level' => $phpstanLevel,
            'phpstan_level_ok' => $phpstanLevel !== null && $phpstanLevel >= self::MIN_PHPSTAN_LEVEL,
            'cs_fixer_binary' => $this->binary('php-cs-fixer') !== null,
            'phpstan_binary' => $this->binary('phpstan') !== null,
            // Declared in `require` or `require-dev`, or installed — a
            // PHPStan that came in through another package counts.
            'composer_require_dev' => array_map(
                fn (string $package): bool => $this->packagePresent($composer, $package),
                array_combine($this->wantedPackages($composer), $this->wantedPackages($composer))
            ),
            'scope' => $this->config->qualityScope(),
            'baseline' => $this->baselineIncluded(),
            'min_phpstan_level' => self::MIN_PHPSTAN_LEVEL,
        ];
    }

    public function healthy(): bool
    {
        $status = $this->status();

        return $status['cs_fixer_config']
            && $status['phpstan_config']
            && $status['phpstan_level_ok']
            && $status['composer_require_dev'][self::CS_FIXER_PACKAGE]
            && $status['composer_require_dev'][self::PHPSTAN_PACKAGE];
    }

    /**
     * PHP-CS-Fixer, then PHPStan. Under `quality_scope: CHANGED` PHP-CS-Fixer reads only
     * the PHP files the branch changed (`--fix` formats only those), and
     * PHPStan still reads the project: a change can break a caller in a
     * file it did not touch. The baseline keeps what was there before.
     *
     * @return array{ok: bool, scope: string, files: int|null, baseline: bool, cs_fixer: array<string, mixed>, phpstan: array<string, mixed>}
     */
    public function run(bool $fix = false): array
    {
        $scope = $this->config->qualityScope();
        $files = $scope === 'CHANGED' ? $this->changedPhpFiles() : null;

        if ($scope === 'CHANGED' && $files === null) {
            // Not a Git repository: there is no base to measure a change from.
            $scope = 'ALL';
        }

        $fixer = $files === null
            ? $this->runCsFixer($fix)
            : $this->runCsFixerOn($files, $fix);
        $phpstan = $this->runPhpstan();

        return [
            'ok' => $fixer['ok'] && $phpstan['ok'],
            'scope' => $scope,
            'files' => $files === null ? null : count($files),
            'baseline' => $this->baselineIncluded(),
            'cs_fixer' => $fixer,
            'phpstan' => $phpstan,
        ];
    }

    /**
     * Write the PHPStan baseline — every error the project has today — and
     * include it from the PHPStan config, so the gate holds the code to
     * the level from now on without asking for the past to be fixed first.
     *
     * @return array{ok: bool, file: string, included: bool, config: string|null, output: string}
     */
    public function baseline(): array
    {
        $run = $this->runBinary('phpstan', [
            'analyse',
            '--generate-baseline='.self::BASELINE_FILE,
            '--allow-empty-baseline',
            '--no-progress',
            '--memory-limit=1G',
        ]);

        // The committed file, when `phpstan.neon` is only what one machine
        // adds to it: the baseline is of everybody.
        $configs = $this->phpstanConfigPaths();
        $config = $configs === [] ? null : $configs[count($configs) - 1];
        $included = $run['ok'] && $config !== null && $this->includeBaseline($config);

        return [
            'ok' => $run['ok'] && $included,
            'file' => self::BASELINE_FILE,
            'included' => $included,
            'config' => $config === null ? null : basename($config),
            'output' => $run['output'],
        ];
    }

    /**
     * Whether the PHPStan config includes the baseline and the file is there.
     */
    public function baselineIncluded(): bool
    {
        if (!is_file(App::path(self::BASELINE_FILE))) {
            return false;
        }

        foreach ($this->phpstanConfigPaths() as $config) {
            if (preg_match('/^\s*-\s*[\'"]?'.preg_quote(self::BASELINE_FILE, '/').'[\'"]?\s*$/m', (string) file_get_contents($config)) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The PHP files the branch changed that are still on disk, or null
     * outside a Git repository.
     *
     * @return list<string>|null
     */
    public function changedPhpFiles(): ?array
    {
        $changed = $this->git->changedFiles();

        if ($changed === null) {
            return null;
        }

        return array_values(array_filter($changed, static fn (string $file): bool => str_ends_with($file, '.php')
            && !str_starts_with($file, 'vendor/')
            && is_file(App::path($file))));
    }

    /**
     * PHP-CS-Fixer on the paths of its config, or on some files of them:
     * `intersection` keeps out what the config leaves out.
     *
     * @param list<string> $files
     *
     * @return array{ok: bool, exit_code: int, output: string, findings: list<string>}
     */
    protected function runCsFixer(bool $fix, array $files = []): array
    {
        $config = $this->firstFile(self::CS_FIXER_FILES);
        $arguments = array_merge(
            ['fix', '-v', '--format=json', '--show-progress=none', '--no-interaction'],
            $config !== null ? ['--config='.$config] : [],
            $fix ? [] : ['--dry-run', '--diff'],
            $files !== [] ? ['--path-mode=intersection', '--', ...$files] : [],
        );

        // It refuses a PHP newer than the ones it knows, which is every new PHP
        // for months. What it writes it parses again, PHPStan reads it next,
        // and the diff is under Git.
        $run = $this->runBinary('php-cs-fixer', $arguments, ['PHP_CS_FIXER_IGNORE_ENV' => '1']);
        $report = $this->json($run['stdout']);
        $changed = is_array($report['files'] ?? null) ? $report['files'] : null;

        // No report: a config that does not load, a file that does not parse.
        if ($changed === null) {
            return $this->unread($run);
        }

        $findings = [];
        $output = [];

        foreach ($changed as $file) {
            $rules = array_map('strval', is_array($file['appliedFixers'] ?? null) ? $file['appliedFixers'] : []);
            $line = ($fix ? 'fixed ' : '').$file['name'].($rules !== [] ? ': '.implode(', ', $rules) : '');
            $findings[] = $line;
            $output[] = rtrim($line."\n".str_replace(App::path().'/', '', (string) ($file['diff'] ?? '')));
        }

        // With a file it cannot parse it reports the others and says so here.
        if (!$run['ok'] && $findings === []) {
            return $this->unread($run);
        }

        return ['ok' => $run['ok'], 'exit_code' => $run['exit_code'], 'output' => implode("\n", $output), 'findings' => $findings];
    }

    /**
     * @param list<string> $files
     *
     * @return array{ok: bool, exit_code: int, output: string, findings: list<string>}
     */
    protected function runCsFixerOn(array $files, bool $fix): array
    {
        if ($files === []) {
            return ['ok' => true, 'exit_code' => 0, 'output' => 'No PHP file changed on this branch.', 'findings' => ['No PHP file changed on this branch.']];
        }

        $result = ['ok' => true, 'exit_code' => 0, 'output' => '', 'findings' => []];

        foreach (array_chunk($files, self::CS_FIXER_BATCH) as $batch) {
            $run = $this->runCsFixer($fix, $batch);
            $result['ok'] = $result['ok'] && $run['ok'];
            $result['exit_code'] = $result['exit_code'] === 0 ? $run['exit_code'] : $result['exit_code'];
            $result['output'] = trim($result['output']."\n".$run['output']);
            $result['findings'] = array_merge($result['findings'], $run['findings']);
        }

        return $result;
    }

    /**
     * PHPStan on the paths of its config, one line per error.
     *
     * @return array{ok: bool, exit_code: int, output: string, findings: list<string>}
     */
    protected function runPhpstan(): array
    {
        $run = $this->runBinary('phpstan', ['analyse', '--no-progress', '--no-interaction', '--error-format=json', '--memory-limit=1G']);
        $report = $this->json($run['stdout']);

        // The config it cannot read, a class it cannot load: said in words.
        if (!is_array($report['files'] ?? null)) {
            return $this->unread($run);
        }

        $root = App::path().'/';
        $findings = array_map('strval', is_array($report['errors'] ?? null) ? $report['errors'] : []);

        foreach ($report['files'] as $path => $file) {
            $path = str_starts_with((string) $path, $root) ? substr((string) $path, strlen($root)) : (string) $path;

            foreach (is_array($file['messages'] ?? null) ? $file['messages'] : [] as $message) {
                $findings[] = $path.':'.($message['line'] ?? '?').' '.trim((string) $message['message']).(isset($message['identifier']) ? ' ['.$message['identifier'].']' : '');
            }
        }

        return ['ok' => $run['ok'], 'exit_code' => $run['exit_code'], 'output' => $findings === [] ? 'No errors.' : implode("\n", $findings), 'findings' => $findings];
    }

    /**
     * A run that gave no report: what the tool said instead.
     *
     * @param array{ok: bool, exit_code: int, output: string} $run
     *
     * @return array{ok: bool, exit_code: int, output: string, findings: list<string>}
     */
    protected function unread(array $run): array
    {
        return ['ok' => $run['ok'], 'exit_code' => $run['exit_code'], 'output' => $run['output'], 'findings' => $this->findings($run['output'])];
    }

    /**
     * The report of a tool: the first line that opens one, whatever a
     * plugin or a deprecation printed around it.
     *
     * @return array<string, mixed>|null
     */
    protected function json(string $output): ?array
    {
        $start = strpos($output, '{"');
        $decoded = $start === false ? null : json_decode(trim(substr($output, $start)), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Add the baseline to the `includes:` of the PHPStan config, or open
     * that list. The rest of the file stays as it is.
     */
    protected function includeBaseline(string $config): bool
    {
        $content = (string) file_get_contents($config);

        if (preg_match('/^\s*-\s*[\'"]?'.preg_quote(self::BASELINE_FILE, '/').'[\'"]?\s*$/m', $content) === 1) {
            return true;
        }

        $content = (string) preg_replace('/^includes:[ \t]*\[\s*\][ \t]*$/m', 'includes:', $content);

        if (preg_match('/^includes:[ \t]*\R((?:[ \t]+)-)?/m', $content, $match, PREG_OFFSET_CAPTURE) === 1) {
            $indent = isset($match[1]) ? rtrim($match[1][0], '-') : '    ';
            $at = $match[0][1] + strlen(rtrim($match[0][0], " \t-"));
            $content = substr($content, 0, $at).$indent.'- '.self::BASELINE_FILE."\n".substr($content, $at);
        } else {
            $content = "includes:\n    - ".self::BASELINE_FILE."\n\n".$content;
        }

        AtomicFile::write($config, $content);

        return true;
    }

    /**
     * Envelope view of a quality run. Findings only, unless `$verbose`
     * keeps the raw tool stdout inside the JSON.
     *
     * @param array{ok: bool, scope?: string, files?: int|null, baseline?: bool, cs_fixer: array<string, mixed>, phpstan: array<string, mixed>} $run
     *
     * @return array{ok: bool, scope: string, files: int|null, baseline: bool, cs_fixer: array<string, mixed>, phpstan: array<string, mixed>}
     */
    public function present(array $run, bool $verbose = false): array
    {
        $fixer = $this->presentTool($run['cs_fixer'] ?? []);
        $phpstan = $this->presentTool($run['phpstan'] ?? []);

        if ($verbose) {
            $fixer['output'] = (string) ($run['cs_fixer']['output'] ?? '');
            $phpstan['output'] = (string) ($run['phpstan']['output'] ?? '');
        }

        return [
            'ok' => $fixer['ok'] && $phpstan['ok'],
            'scope' => $run['scope'] ?? 'ALL',
            'files' => $run['files'] ?? null,
            'baseline' => $run['baseline'] ?? false,
            'cs_fixer' => $fixer,
            'phpstan' => $phpstan,
        ];
    }

    /**
     * @param array<string, mixed> $tool
     *
     * @return array{ok: bool, exit_code: int, summary: string, findings: list<string>}
     */
    public function presentTool(array $tool): array
    {
        $output = (string) ($tool['output'] ?? '');
        $findings = is_array($tool['findings'] ?? null) ? array_values($tool['findings']) : $this->findings($output);
        $ok = (bool) ($tool['ok'] ?? false);

        return [
            'ok' => $ok,
            'exit_code' => (int) ($tool['exit_code'] ?? 1),
            'summary' => $ok ? 'pass' : ($findings[0] ?? 'fail'),
            'findings' => $findings,
        ];
    }

    /**
     * The lines of a tool, without its progress dots, its rules, and its
     * greetings.
     *
     * @return list<string>
     */
    public function findings(string $output): array
    {
        $findings = [];

        foreach (preg_split("/\r\n|\n|\r/", $output) ?: [] as $line) {
            $trim = trim($line);

            if ($trim === '' || $this->isProgressLine($trim)) {
                continue;
            }

            $findings[] = $trim;
        }

        return $findings;
    }

    protected function isProgressLine(string $line): bool
    {
        return preg_match('/^[.\s✓✔✕✖×E]+$/u', $line) === 1
            || preg_match('/^[─━=\-\s]+$/u', $line) === 1
            // How PHP-CS-Fixer introduces itself before it says what is wrong.
            || preg_match('/^(PHP CS Fixer \d|PHP runtime: |Loaded config |Running analysis on |If you need help while |You are running PHP CS Fixer on |Paths from configuration )/', $line) === 1;
    }

    /**
     * The gate packages the project neither declares nor has installed.
     *
     * @return list<string>
     */
    public function missingPackages(): array
    {
        $composer = $this->readComposerManifest();

        return array_values(array_filter(
            $this->wantedPackages($composer),
            fn (string $package): bool => !$this->packagePresent($composer, $package)
        ));
    }

    /**
     * The packages of the gate for this project: the extension for Doctrine
     * only where there is one.
     *
     * @param array<string, mixed>|null $composer
     *
     * @return list<string>
     */
    protected function wantedPackages(?array $composer): array
    {
        $doctrine = isset($composer['require']['doctrine/orm']) || (new ComposerFiles(App::path()))->version('doctrine/orm') !== null;

        return array_values(array_filter(
            array_keys(self::PACKAGE_CONSTRAINTS),
            static fn (string $package): bool => $package !== self::PHPSTAN_DOCTRINE_PACKAGE || $doctrine
        ));
    }

    /**
     * @param list<string> $missing
     *
     * @return array{installed: bool, present: bool, output: string|null, error: string|null}
     */
    protected function requirePackages(string $binary, array $missing): array
    {
        if ($missing === []) {
            return ['installed' => false, 'present' => true, 'output' => 'Packages already present.', 'error' => null];
        }

        $process = new Process(array_merge(
            [$binary, 'require', '--dev', '--no-interaction', '--no-progress', '--no-scripts'],
            array_map(static fn (string $package): string => $package.':'.self::PACKAGE_CONSTRAINTS[$package], $missing)
        ), App::path());
        $process->setTimeout(600);

        try {
            $process->mustRun();

            return ['installed' => true, 'present' => true, 'output' => trim($process->getOutput()), 'error' => null];
        } catch (ProcessFailedException $exception) {
            return [
                'installed' => false,
                'present' => false,
                'output' => trim($process->getOutput()),
                'error' => (trim($process->getErrorOutput()) ?: $exception->getMessage())
                    ."\nRun: composer require --dev ".$this->requireArguments($missing),
            ];
        }
    }

    /**
     * @return list<string> the scripts added
     */
    protected function addScripts(string $binary): array
    {
        $existing = $this->readComposerManifest()['scripts'] ?? [];
        $added = [];

        foreach (self::SCRIPTS as $name => $command) {
            if (is_array($existing) && array_key_exists($name, $existing)) {
                continue;
            }

            $process = new Process([$binary, 'config', 'scripts.'.$name, $command], App::path());
            $process->setTimeout(60);
            $process->run();

            if ($process->isSuccessful()) {
                $added[] = $name;
            }
        }

        return $added;
    }

    /**
     * Without Composer: the packages and the scripts are written into
     * `composer.json` for the next `composer update`. Its indentation and
     * the order of its keys are kept, slashes and non-ASCII stay as they
     * are; a package goes in sorted only when `sort-packages` asks for it.
     *
     * @param list<string> $missing
     *
     * @return array{merged: bool, scripts: list<string>, require_dev: list<string>}
     */
    protected function declareInManifest(array $missing): array
    {
        $path = App::path('composer.json');
        $decoded = $this->readComposerManifest();

        if ($decoded === null) {
            return ['merged' => false, 'scripts' => [], 'require_dev' => []];
        }

        $scripts = [];

        foreach (self::SCRIPTS as $name => $command) {
            if (!isset($decoded['scripts'][$name])) {
                $decoded['scripts'][$name] = $command;
                $scripts[] = $name;
            }
        }

        foreach ($missing as $package) {
            $decoded['require-dev'][$package] = self::PACKAGE_CONSTRAINTS[$package];
        }

        if ($scripts === [] && $missing === []) {
            return ['merged' => false, 'scripts' => [], 'require_dev' => []];
        }

        if ($missing !== [] && ($decoded['config']['sort-packages'] ?? false) === true) {
            ksort($decoded['require-dev']);
        }

        $raw = (string) file_get_contents($path);
        $indent = preg_match('/^([ \t]+)"/m', $raw, $match) === 1 ? $match[1] : '    ';
        $json = (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($indent !== '    ') {
            $json = (string) preg_replace_callback('/^((?:    )+)/m', static fn (array $m): string => str_repeat($indent, intdiv(strlen($m[1]), 4)), $json);
        }

        AtomicFile::write($path, $json."\n");

        return ['merged' => true, 'scripts' => $scripts, 'require_dev' => $missing];
    }

    /**
     * @param list<string> $packages
     */
    protected function requireArguments(array $packages): string
    {
        return implode(' ', array_map(
            static fn (string $package): string => '"'.$package.':'.self::PACKAGE_CONSTRAINTS[$package].'"',
            $packages
        ));
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     *
     * @return array{ok: bool, exit_code: int, output: string, stdout: string}
     */
    protected function runBinary(string $tool, array $arguments = [], array $environment = []): array
    {
        $binary = $this->binary($tool);

        if ($binary === null) {
            return [
                'ok' => false,
                'exit_code' => 127,
                'output' => $tool.' binary not found. Run composer install after partitura:install.',
                'stdout' => '',
            ];
        }

        // With the PHP that runs Partitura: the `php` of the machine may be
        // another one, and both tools judge the code by theirs.
        $php = (new PhpExecutableFinder())->find(false);
        $command = $php !== false && str_contains((string) file_get_contents($binary, false, null, 0, 64), 'php') ? [$php, $binary] : [$binary];
        $process = new Process(array_merge($command, $arguments), App::path(), $environment);
        $process->setTimeout(600);
        $process->run();

        return [
            'ok' => $process->isSuccessful(),
            'exit_code' => $process->getExitCode() ?? 1,
            'output' => trim($process->getOutput()."\n".$process->getErrorOutput()),
            'stdout' => $process->getOutput(),
        ];
    }

    /**
     * Where a tool is: with the packages of the project, or in the folder of
     * its own that the documentation of PHP-CS-Fixer suggests.
     */
    protected function binary(string $tool): ?string
    {
        foreach (['vendor/bin/'.$tool, 'tools/'.$tool.'/vendor/bin/'.$tool] as $candidate) {
            if (is_file(App::path($candidate))) {
                return App::path($candidate);
            }
        }

        return null;
    }

    protected function stubPath(string $file): string
    {
        return dirname(__DIR__, 2).'/resources/stubs/'.$file;
    }

    /**
     * The PHPStan config for this project: the extensions it will have, the
     * folders it has, and the container its kernel writes.
     */
    protected function phpstanStub(): string
    {
        $composer = $this->readComposerManifest();
        $includes = [];

        // The installer includes the extensions by itself, and PHPStan
        // refuses a file that is included twice.
        if (!$this->packagePresent($composer, 'phpstan/extension-installer')) {
            foreach ([self::PHPSTAN_SYMFONY_PACKAGE, self::PHPSTAN_DOCTRINE_PACKAGE] as $package) {
                if (in_array($package, $this->wantedPackages($composer), true)) {
                    $includes[] = 'vendor/'.$package.'/extension.neon';
                    $includes[] = 'vendor/'.$package.'/rules.neon';
                }
            }
        }

        $paths = array_values(array_filter(['config', 'migrations', 'public', 'src', 'tests'], static fn (string $folder): bool => is_dir(App::path($folder))));
        $containers = glob(App::path('var/cache/dev/*DevDebugContainer.xml')) ?: [];
        $list = static fn (array $items, string $indent): string => implode("\n", array_map(static fn (string $item): string => $indent.'- '.$item, $items));

        return strtr((string) file_get_contents($this->stubPath('phpstan.dist.neon')), [
            '{includes}' => $includes === [] ? 'includes: []' : "includes:\n".$list($includes, '    '),
            '{paths}' => $list($paths === [] ? ['src'] : $paths, '        '),
            // The recipe of PHPUnit writes it, with a check for a Dotenv older than any
            // this package runs on: the first run of the gate is not to fail on it.
            '{excluded}' => is_file(App::path('tests/bootstrap.php'))
                ? "\n    # From the recipe of PHPUnit, with a check for versions older than yours.\n    excludePaths:\n        - tests/bootstrap.php\n"
                : '',
            '{container}' => 'var/cache/dev/'.($containers === [] ? 'App_KernelDevDebugContainer.xml' : basename($containers[0])),
        ]);
    }

    /**
     * @param list<string> $files
     */
    protected function firstFile(array $files): ?string
    {
        foreach ($files as $file) {
            if (is_file(App::path($file))) {
                return $file;
            }
        }

        return null;
    }

    /**
     * The config PHPStan reads, and the files of the project it includes:
     * `phpstan.neon` is often what one machine adds to the committed one.
     *
     * @return list<string>
     */
    protected function phpstanConfigPaths(): array
    {
        $first = $this->firstFile(self::PHPSTAN_FILES);

        if ($first === null) {
            return [];
        }

        $paths = [App::path($first)];

        foreach (self::PHPSTAN_FILES as $file) {
            if ($file !== $first && is_file(App::path($file)) && preg_match('/^\s*-\s*[\'"]?(?:%\w+%\/|\.\/)?'.preg_quote($file, '/').'[\'"]?\s*$/m', (string) file_get_contents($paths[0])) === 1) {
                $paths[] = App::path($file);
            }
        }

        return $paths;
    }

    protected function detectPHPStanLevel(): ?int
    {
        foreach ($this->phpstanConfigPaths() as $path) {
            if (preg_match('/^\s*level:\s*[\'"]?(\d+|max)[\'"]?\s*(?:#.*)?$/m', (string) file_get_contents($path), $matches) === 1) {
                return $matches[1] === 'max' ? 10 : (int) $matches[1];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readComposerManifest(): ?array
    {
        $path = App::path('composer.json');

        if (!is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed>|null $composer
     */
    protected function packagePresent(?array $composer, string $package): bool
    {
        foreach (['require', 'require-dev'] as $section) {
            if (is_array($composer[$section] ?? null) && array_key_exists($package, $composer[$section])) {
                return true;
            }
        }

        return class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package);
    }

    protected function composerBinary(): ?string
    {
        $candidates = ['composer', 'composer.phar'];

        foreach ($candidates as $candidate) {
            $process = new Process([$candidate, '--version']);
            $process->run();

            if ($process->isSuccessful()) {
                return $candidate;
            }
        }

        return null;
    }
}
