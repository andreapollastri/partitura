<?php

declare(strict_types=1);

namespace Partitura\Service;

use Partitura\Service\Stack\PackageConfig;
use Partitura\Support\App;
use Partitura\Support\DotenvVariables;

/**
 * Whether the tests have a database of their own.
 *
 * A test that uses `ResetDatabase` empties the database it is given. Run
 * by hand that is a known risk; run by an agent, story after story, it is a
 * matter of time. So before Partitura starts a test run it reads what the
 * run would use — `phpunit.dist.xml`, `.env.test`, the environment, the
 * configuration of Doctrine for `test` — and compares it with the database
 * of development. Nothing is connected to.
 */
class TestDatabaseService
{
    /** What empties a database: the reset of Foundry, the traits of Hautelook, the commands, the purgers. */
    protected const RESETS = '/\b(ResetDatabase|(Refresh|Reload|Recreate)DatabaseTrait)\b'
        .'|\bdoctrine:(database|schema):drop\b|\bdoctrine:migrations:migrate\W+first\b|->(dropDatabase|dropSchema)\s*\(/';

    /** What deletes the rows and leaves the tables: a transaction undoes it. */
    protected const PURGES = '/\b(ORMPurger|DatabaseToolCollection)\b|\b(doctrine|hautelook):fixtures:load\b(?![\s\S]{0,120}--append)/';

    /** The port of a server that names none. */
    protected const PORTS = ['mysql' => '3306', 'pgsql' => '5432', 'sqlsrv' => '1433', 'oci' => '1521', 'db2' => '50000'];

    public function __construct(protected PackageConfig $packages)
    {
    }

    /**
     * @return array{
     *     isolated: bool,
     *     by: string|null,
     *     problem: string|null,
     *     fix: string|null,
     *     database: string|null,
     *     resets: list<string>
     * }
     */
    public function inspect(): array
    {
        $file = $this->phpunitFile();
        $phpunit = $file === null ? [] : $this->phpunitVariables($file);
        $testing = $this->testing($file, $phpunit);
        $working = $this->working();
        $shared = null;
        $by = null;
        $database = null;

        foreach ($this->resetConnections($testing) as $connection) {
            $development = $this->database($connection, $working, $this->variablesOf($working, null, [], true));
            $test = $this->database($connection, $testing, $this->variablesOf($testing, $file, $phpunit, false));
            $database ??= $this->name($development);

            // No database, or none of development: nothing to empty by mistake.
            if ($test['key'] === null || $development['key'] === null) {
                continue;
            }

            if ($test['key'] === 'memory' || $test['key'] !== $development['key']) {
                $by ??= $this->difference($connection, $test, $development, $working, $testing);

                continue;
            }

            $shared = $test;
            $database = $this->name($development);

            break;
        }

        return [
            'isolated' => $shared === null,
            'by' => $shared === null ? $by : null,
            'problem' => $shared === null ? null : $this->problem($shared, $testing, $file),
            'fix' => $shared === null ? null : $this->fix($shared, $testing, $file),
            'database' => $database,
            'resets' => $this->resetting(),
        ];
    }

    /**
     * Why the tests must not be started, or null when they may: they empty
     * their database, and it is the one the developer works on.
     *
     * @return array{message: string, hint: string, database: string|null, resets: list<string>}|null
     */
    public function danger(): ?array
    {
        $found = $this->inspect();

        if ($found['isolated'] || $found['resets'] === []) {
            return null;
        }

        return [
            'message' => 'The tests would empty the development database'.($found['database'] !== null ? ' ('.$found['database'].')' : '')
                .': '.$found['resets'][0].(count($found['resets']) > 1 ? ' and '.(count($found['resets']) - 1).' more' : '').' reset the database they run on. '.$found['problem'].'.',
            'hint' => (string) $found['fix'],
            'database' => $found['database'],
            'resets' => array_slice($found['resets'], 0, 5),
        ];
    }

    /**
     * The files that empty the database: those under `tests/`, comments and
     * unused imports left out, and the configuration of PHPUnit when it has
     * Foundry reset before every test.
     *
     * @return list<string>
     */
    public function resetting(): array
    {
        $found = [];
        $file = $this->phpunitFile();
        $configuration = $file === null ? '' : (string) preg_replace('/<!--.*?-->/s', '', (string) file_get_contents($file));

        if (preg_match('/name="enabled-auto-reset"\s+value="true"/', $configuration) === 1) {
            $found[] = basename((string) $file);
        }

        // With it each test runs inside a transaction that is undone: the
        // rows a test deletes come back, a table it drops may not.
        $undone = str_contains($configuration, 'DAMA\\DoctrineTestBundle\\');
        $root = App::path('tests');

        if (!is_dir($root)) {
            return $found;
        }

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            // Most files name none of them: only the others are tokenized.
            if (!$this->resets($source, $undone)) {
                continue;
            }

            if ($this->resets($this->used($source), $undone)) {
                $found[] = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen(App::path()))), '/');
            }
        }

        sort($found);

        return $found;
    }

    protected function resets(string $source, bool $undone): bool
    {
        return preg_match(self::RESETS, $source) === 1 || (!$undone && preg_match(self::PURGES, $source) === 1);
    }

    /**
     * The code without its comments and without its imports. A `use` inside
     * a class is not an import: it is the trait at work.
     */
    protected function used(string $source): string
    {
        $code = '';
        $depth = 0;
        $importing = false;
        $before = '';

        foreach (\PhpToken::tokenize($source) as $token) {
            if ($token->is([T_COMMENT, T_DOC_COMMENT, T_WHITESPACE])) {
                $code .= ' ';

                continue;
            }

            // After a parenthesis it is what a closure takes with it.
            $importing = $importing || ($token->is(T_USE) && $depth === 0 && $before !== ')');

            if (!$importing) {
                $depth += $token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) ? 1 : ($token->is('}') ? -1 : 0);
                $code .= $token->text;
            }

            if ($token->is(';')) {
                $importing = false;
            }

            $before = $token->text;
        }

        return $code;
    }

    protected function phpunitFile(): ?string
    {
        foreach (['phpunit.xml', 'phpunit.dist.xml', 'phpunit.xml.dist'] as $file) {
            if (is_file(App::path($file))) {
                return App::path($file);
            }
        }

        return null;
    }

    /**
     * What the `<php>` section sets: variable → value, and whether it wins
     * over one that is already there.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function phpunitVariables(string $file): array
    {
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string((string) file_get_contents($file));
        libxml_use_internal_errors($previous);

        if ($document === false) {
            return [];
        }

        $variables = [];

        foreach ([...($document->xpath('//php/env') ?: []), ...($document->xpath('//php/server') ?: [])] as $node) {
            $variables[(string) $node['name']] = [(string) $node['value'], (string) $node['force'] === 'true'];
        }

        return $variables;
    }

    /**
     * The environment the developer works in: the one the files name.
     */
    protected function working(): string
    {
        $named = DotenvVariables::values(App::path('.env.local'))['APP_ENV'] ?? DotenvVariables::values(App::path('.env'))['APP_ENV'] ?? '';

        return in_array($named, ['', 'test'], true) ? 'dev' : $named;
    }

    /**
     * The environment the tests run in. Without a word in the configuration
     * of PHPUnit it is the one of `.env`, which is that of development.
     *
     * @param array<string, array{0: string, 1: bool}> $phpunit
     */
    protected function testing(?string $file, array $phpunit): string
    {
        if ($file === null) {
            return 'test';
        }

        $outside = DotenvVariables::outside('APP_ENV');
        [$value, $force] = $phpunit['APP_ENV'] ?? ['', false];

        return $value !== '' && ($force || $outside === null) ? $value : ($outside ?? $this->working());
    }

    /**
     * The value of a variable in one environment, and who sets it. What the
     * shell or the CI job sets wins over a dotenv file, and over PHPUnit
     * unless it says force="true". The database of a CI job is no one's
     * work, nor is one whose name says it is for tests: neither stands for
     * the one of development.
     *
     * @param array<string, array{0: string, 1: bool}> $phpunit
     *
     * @return \Closure(string): array{value: string|null, source: string|null}
     */
    protected function variablesOf(string $environment, ?string $file, array $phpunit, bool $development): \Closure
    {
        return function (string $name) use ($environment, $file, $phpunit, $development): array {
            $outside = DotenvVariables::outside($name);

            if ($development && $outside !== null && (DotenvVariables::outside('CI') !== null || preg_match('~[/_-]tests?\d*(\?|$)~i', $outside) === 1)) {
                $outside = null;
            }

            if (isset($phpunit[$name]) && ($phpunit[$name][1] || $outside === null)) {
                return ['value' => $phpunit[$name][0], 'source' => basename((string) $file)];
            }

            if ($outside !== null) {
                return ['value' => $outside, 'source' => 'the environment'];
            }

            foreach ($this->files($environment) as $source => $values) {
                if (isset($values[$name])) {
                    return ['value' => $values[$name], 'source' => $source];
                }
            }

            // The vault of the environment has it: its value is not read.
            if ((glob(App::path('config/secrets/'.$environment.'/'.$environment.'.'.$name.'.*')) ?: []) !== []) {
                return ['value' => 'secret:'.$environment.':'.$name, 'source' => 'the secrets of '.$environment];
            }

            return ['value' => null, 'source' => null];
        };
    }

    /**
     * What each file of an environment sets, the one that wins first:
     * `.env.local` is not read by `test`, and `.env.local.php` stands for
     * all of them when it was made for that environment.
     *
     * @return array<string, array<string, string>>
     */
    protected function files(string $environment): array
    {
        $dumped = App::path('.env.local.php');

        if (is_file($dumped)) {
            $values = (static fn (string $file): mixed => include $file)($dumped);

            if (is_array($values) && ($values['APP_ENV'] ?? $environment) === $environment) {
                return ['.env.local.php' => array_filter($values, is_string(...))];
            }
        }

        $files = [];

        foreach (['.env.'.$environment.'.local', '.env.'.$environment, ...($environment === 'test' ? [] : ['.env.local']), '.env'] as $file) {
            $files[$file] = DotenvVariables::values(App::path($file));
        }

        return $files;
    }

    /**
     * The connections a reset empties: the default one, and those Foundry
     * is told of.
     *
     * @return non-empty-list<string|null>
     */
    protected function resetConnections(string $environment): array
    {
        $told = $this->packages->get(rtrim(App::path(), '/'), $environment, 'zenstruck_foundry.orm.reset.connections');
        $told = is_array($told) ? array_values(array_filter($told, is_string(...))) : [];

        return array_values(array_unique([null, ...$told], SORT_REGULAR));
    }

    /**
     * How Doctrine is told of a connection in one environment.
     *
     * @return array<string, mixed>
     */
    protected function configuration(?string $connection, string $environment): array
    {
        $connections = [];
        $default = null;

        foreach ($this->packages->where(rtrim(App::path(), '/'), $environment, 'doctrine.dbal') as $found) {
            $values = is_array($found['value']) ? $found['value'] : [];
            $default = is_string($values['default_connection'] ?? null) ? $values['default_connection'] : $default;

            // A connection written without its name is the default one.
            $named = is_array($values['connections'] ?? null) ? $values['connections'] : [$default ?? 'default' => $values];

            $connections = array_replace_recursive($connections, array_filter($named, is_array(...)));
        }

        $default ??= isset($connections['default']) || $connections === [] ? 'default' : (string) array_key_first($connections);
        $values = $connections[$connection ?? $default] ?? [];
        $values = is_array($values['primary'] ?? null) ? array_replace($values, $values['primary']) : $values;

        // Written as PHP for the container only, or not at all: the address
        // is where the recipe of Doctrine puts it.
        if ($connection === null && array_intersect(['url', 'dbname', 'path', 'memory', 'host'], array_keys($values)) === []) {
            $values['url'] = '%env(resolve:DATABASE_URL)%';
        }

        $php = App::path('config/packages/doctrine.php');

        if (!isset($values['dbname_suffix']) && $environment === 'test' && is_file($php) && preg_match('/dbname_suffix|dbnameSuffix/', (string) file_get_contents($php)) === 1) {
            $values['dbname_suffix'] = '_test';
        }

        return $values;
    }

    /**
     * What tells the database of one environment from another: the file,
     * or the server and the name. Not the user, nor the version.
     *
     * @param \Closure(string): array{value: string|null, source: string|null} $variables
     *
     * @return array{key: string|null, name: string|null, file: bool, suffix: string, suffixed: string|null, source: string|null}
     */
    protected function database(?string $connection, string $environment, \Closure $variables): array
    {
        $configuration = $this->configuration($connection, $environment);
        $source = null;
        $suffixed = null;
        $values = [];

        foreach (['url', 'driver', 'host', 'port', 'unix_socket', 'dbname', 'path', 'memory', 'dbname_suffix'] as $key) {
            if (!isset($configuration[$key])) {
                continue;
            }

            $from = null;
            $values[$key] = $this->resolve($configuration[$key], $environment, $variables, $from);
            $key === 'dbname_suffix' ? $suffixed = $from : $source ??= $from;
        }

        $suffix = $values['dbname_suffix'] ?? '';
        $url = $values['url'] ?? '';

        // An address wins over what is written next to it.
        if ($url !== '') {
            $values = [...$values, ...$this->parsed($url)];
        }

        $driver = $this->driver($values['driver'] ?? '');
        $name = $values['dbname'] ?? null;
        $path = $values['path'] ?? null;
        $about = ['name' => null, 'file' => $driver === 'sqlite' || $path !== null, 'suffix' => $suffix, 'suffixed' => $suffixed, 'source' => $source];

        if ($about['file']) {
            if (in_array($values['memory'] ?? '', ['1', 'true'], true) || $path === ':memory:') {
                return ['key' => 'memory', ...$about];
            }

            if ($path === null || $path === '') {
                return ['key' => null, ...$about];
            }

            $path = str_starts_with($path, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1 ? $path : App::path($path);
            $path = (string) preg_replace('~/(\./)*/*~', '/', str_replace('\\', '/', $path));

            return ['key' => $path, ...$about, 'name' => ltrim(str_replace(str_replace('\\', '/', App::path()), '', $path), '/')];
        }

        if (isset($values['opaque'])) {
            return ['key' => $values['opaque'], ...$about];
        }

        if ($name === null || $name === '') {
            return ['key' => null, ...$about];
        }

        $host = $values['unix_socket'] ?? strtolower($values['host'] ?? '');
        $server = in_array($host, ['', 'localhost', '::1', '[::1]'], true) ? '127.0.0.1' : $host;
        $port = isset($values['unix_socket']) ? '' : (($values['port'] ?? '') ?: self::PORTS[$driver] ?? '');

        return ['key' => $server.':'.$port.'/'.$name.$suffix, ...$about, 'name' => $name.$suffix];
    }

    /**
     * What an address holds. One that is not an address — the vault keeps
     * it, a processor makes it — only tells itself from another.
     *
     * @return array<string, string>
     */
    protected function parsed(string $url): array
    {
        if (preg_match('/^(?:pdo-)?sqlite3?:/i', $url) === 1) {
            $path = (string) preg_replace('~^[^:]+:(?://(?:[^/@]*@)?(?:localhost)?/)?|\?.*$~i', '', $url);

            return ['driver' => 'sqlite', 'path' => str_contains($url, ':memory:') ? ':memory:' : rawurldecode($path)];
        }

        $parts = parse_url($url);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return ['opaque' => 'unknown:'.hash('sha256', $url)];
        }

        return array_filter([
            'driver' => strtolower($parts['scheme']),
            'host' => $parts['host'],
            'port' => (string) ($parts['port'] ?? ''),
            'dbname' => rawurldecode(ltrim($parts['path'] ?? '', '/')),
        ], static fn (string $value): bool => $value !== '');
    }

    protected function driver(string $driver): string
    {
        return match (true) {
            str_contains($driver, 'sqlite') => 'sqlite',
            str_contains($driver, 'mysql'), str_contains($driver, 'maria') => 'mysql',
            str_contains($driver, 'pg'), str_contains($driver, 'postgres') => 'pgsql',
            str_contains($driver, 'sqlsrv'), str_contains($driver, 'mssql') => 'sqlsrv',
            str_contains($driver, 'oci') => 'oci',
            str_contains($driver, 'db2') => 'db2',
            default => $driver,
        };
    }

    /**
     * A value of the configuration with its variables and its parameters
     * filled in. `$source` becomes who sets the first variable in it.
     *
     * @param \Closure(string): array{value: string|null, source: string|null} $variables
     */
    protected function resolve(mixed $value, string $environment, \Closure $variables, ?string &$source, int $depth = 0): string
    {
        if (!is_scalar($value) || $depth > 5) {
            return is_bool($value) ? ($value ? 'true' : '') : '';
        }

        $value = (string) preg_replace_callback('/%env\(([^()]+)\)%/', function (array $match) use ($environment, $variables, &$source): string {
            $processors = explode(':', $match[1]);
            $found = $variables((string) array_pop($processors));
            $text = $found['value'];
            $source ??= $found['source'];
            $fallback = array_search('default', $processors, true);

            if ($text === null || ($text === '' && $fallback !== false)) {
                $text = $fallback === false
                    ? $this->parameter('env('.$match[1].')', $environment)
                    : $this->parameter($processors[$fallback + 1] ?? '', $environment);
            }

            return is_scalar($text) ? (string) $text : '';
        }, is_bool($value) ? ($value ? 'true' : '') : (string) $value);

        return (string) preg_replace_callback('/%([a-z_][\w.]*)%/i', function (array $match) use ($environment, $variables, &$source, $depth): string {
            $parameter = match ($match[1]) {
                'kernel.project_dir' => rtrim(App::path(), '/'),
                'kernel.environment' => $environment,
                'kernel.cache_dir' => App::path('var/cache/'.$environment),
                default => $this->parameter($match[1], $environment),
            };

            // Not a parameter: a password may hold `%21` and another after it.
            return $parameter === null ? $match[0] : $this->resolve($parameter, $environment, $variables, $source, $depth + 1);
        }, $value);
    }

    protected function parameter(string $name, string $environment): mixed
    {
        $parameters = $this->packages->get(rtrim(App::path(), '/'), $environment, 'parameters');

        return is_array($parameters) ? $parameters[$name] ?? null : null;
    }

    /**
     * Who gives the tests a database of their own.
     *
     * @param array{key: string|null, name: string|null, file: bool, suffix: string, suffixed: string|null, source: string|null} $test
     * @param array{key: string|null, name: string|null, file: bool, suffix: string, suffixed: string|null, source: string|null} $development
     */
    protected function difference(?string $connection, array $test, array $development, string $working, string $testing): string
    {
        $suffix = $test['suffix'] !== $development['suffix'] && !$test['file'];
        $written = fn (string $environment): array => array_diff_key($this->configuration($connection, $environment), ['dbname_suffix' => null]);

        if (!$suffix && $written($testing) === $written($working)) {
            return $test['source'] ?? 'the configuration of Doctrine';
        }

        foreach (array_reverse($this->packages->where(rtrim(App::path(), '/'), $testing, 'doctrine.dbal')) as $found) {
            if ($found['environment'] !== null && (!$suffix || str_contains((string) json_encode($found['value']), 'dbname_suffix'))) {
                return ($suffix ? 'dbname_suffix in ' : '').$found['file'];
            }
        }

        return $suffix
            ? $test['suffixed'] ?? 'dbname_suffix in config/packages/doctrine.php'
            : $test['source'] ?? 'the configuration of Doctrine';
    }

    /**
     * @param array{key: string|null, name: string|null, file: bool, suffix: string, suffixed: string|null, source: string|null} $test
     */
    protected function problem(array $test, string $testing, ?string $file): string
    {
        if ($testing !== 'test') {
            return basename((string) $file).' does not set APP_ENV to test, so the tests run in '.$testing;
        }

        if (!in_array($test['source'], [null, '.env', '.env.local.php'], true)) {
            return ucfirst($test['source'] === 'the environment' ? 'the database the environment' : 'the database '.$test['source']).' names for the tests is the one of development';
        }

        return 'Nothing gives the tests a database of their own: '.($file === null ? 'there is no phpunit.dist.xml' : basename($file).' names none')
            .', '.(is_file(App::path('.env.test')) ? '.env.test names none' : 'there is no .env.test')
            .($test['file'] ? ($test['suffix'] !== '' ? ', and Doctrine adds no dbname_suffix to a file of SQLite' : '') : ', and Doctrine has no dbname_suffix for them');
    }

    /**
     * @param array{key: string|null, name: string|null, file: bool, suffix: string, suffixed: string|null, source: string|null} $test
     */
    protected function fix(array $test, string $testing, ?string $file): string
    {
        $phpunit = $file === null ? 'phpunit.dist.xml' : basename($file);

        if ($testing !== 'test') {
            return 'Add <server name="APP_ENV" value="test" force="true"/> to the <php> section of '.$phpunit.'.';
        }

        if ($test['file']) {
            return $test['source'] === 'the environment'
                ? 'Add <env name="DATABASE_URL" value="sqlite:///:memory:" force="true"/> to the <php> section of '.$phpunit.', or name a file for tests only.'
                : 'Add DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" to .env.test, or name another database for tests only.';
        }

        return "Add dbname_suffix: '_test' to doctrine.dbal under when@test in config/packages/doctrine.yaml, or name a database for tests only"
            .($test['source'] === 'the environment' ? ' in '.$phpunit.' with force="true"' : ' in .env.test')
            .', and make it with php bin/console doctrine:database:create --env=test.';
    }

    /**
     * How the database of development is called in a message: never its
     * address, which carries a password.
     *
     * @param array{key: string|null, name: string|null, file: bool, suffix: string, suffixed: string|null, source: string|null} $database
     */
    protected function name(array $database): ?string
    {
        return $database['name'] ?? ($database['key'] !== null && $database['key'] !== 'memory' ? 'the one of '.($database['source'] ?? 'the configuration') : null);
    }
}
