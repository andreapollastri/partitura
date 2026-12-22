<?php

declare(strict_types=1);

namespace Partitura\Service;

use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Partitura\Service\Stack\PackageConfig;
use Partitura\Support\App;

/**
 * Which migrations ran and which are still to run, as
 * `doctrine:migrations:list` tells it: the files of the configured folders
 * against the table Doctrine Migrations keeps on the connection the viewer
 * reads. The files are read, not loaded, and nothing is migrated from the
 * dashboard.
 */
class DatabaseMigrationService
{
    /** A migration larger than this is a pile of rows: its first part has what is read here. */
    protected const BYTES_PER_FILE = 262144;

    public function __construct(
        protected DatabaseViewerService $database,
        protected DatabaseConnections $databases,
        protected DatabaseSchemaReader $reader,
        protected PackageConfig $packages,
    ) {
    }

    /**
     * Every migration: the ones still to run, then the ones that ran with
     * the moment they did — a file that is no longer there among them —
     * the newest first.
     *
     * @return array{migrations: list<array{name: string, title: string, date: string|null, state: string, executed_at: string|null, execution_time: int|null, path: string|null, package: string|null}>, ran: int, pending: int, missing: int, last: string|null, table: string, installed: bool, error: string|null}
     */
    public function status(): array
    {
        $settings = $this->settings();
        $result = [
            'migrations' => [],
            'ran' => 0,
            'pending' => 0,
            'missing' => 0,
            'last' => null,
            'table' => $settings['table'],
            'installed' => false,
            'error' => null,
        ];

        try {
            $files = $this->files($settings);
            // Without its table nothing ran on this connection: every file is still to run.
            $ran = $this->ran($settings);
        } catch (\Throwable $e) {
            $result['error'] = $this->database->failure($e);

            return $result;
        }

        $result['installed'] = $ran !== null;
        $ran ??= [];

        foreach ($files as $name => $file) {
            $result['migrations'][] = $this->describe((string) $name, isset($ran[$name]) ? 'ran' : 'pending', $ran[$name] ?? null, $file);
        }

        foreach ($ran as $name => $execution) {
            if (!isset($files[$name])) {
                $result['migrations'][] = $this->describe((string) $name, 'missing', $execution, null);
            }
        }

        // What is still to run comes first; within each group, the newest first.
        usort($result['migrations'], static fn (array $a, array $b): int => [$b['state'] === 'pending', $b['name']] <=> [$a['state'] === 'pending', $a['name']]);

        foreach ($result['migrations'] as $migration) {
            ++$result[$migration['state']];
        }

        $moments = array_filter(array_column($ran, 'executed_at'));
        $result['last'] = $moments === [] ? null : max($moments);

        return $result;
    }

    /**
     * What `doctrine_migrations` says: from the bundle when it is there,
     * with what the packages of the application add to it, else from the
     * file, else what Doctrine takes when nothing is said.
     *
     * @return array{folders: array<string, string>, classes: list<string>, nested: bool, table: string, version: string, executed_at: string, execution_time: string}
     */
    public function settings(): array
    {
        $settings = [
            'folders' => [],
            'classes' => [],
            'nested' => false,
            'table' => 'doctrine_migration_versions',
            'version' => 'version',
            'executed_at' => 'executed_at',
            'execution_time' => 'execution_time',
        ];

        $configuration = App::runtime()->optional('doctrine.migrations.configuration');
        $settings = ($configuration === null ? $this->written() : $this->configured($configuration)) + $settings;

        if ($settings['folders'] === [] && $settings['classes'] === []) {
            $settings['folders'] = ['DoctrineMigrations' => App::path('migrations')];
        }

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    protected function configured(object $configuration): array
    {
        try {
            $storage = $configuration->getMetadataStorageConfiguration();
            $settings = [
                'folders' => $configuration->getMigrationDirectories(),
                'classes' => array_values($configuration->getMigrationClasses()),
                'nested' => $configuration->areMigrationsOrganizedByYear() || $configuration->areMigrationsOrganizedByYearAndMonth(),
            ];

            return $storage instanceof TableMetadataStorageConfiguration ? $settings + [
                'table' => $storage->getTableName(),
                'version' => $storage->getVersionColumnName(),
                'executed_at' => $storage->getExecutedAtColumnName(),
                'execution_time' => $storage->getExecutionTimeColumnName(),
            ] : $settings;
        } catch (\Throwable) {
            return $this->written();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function written(): array
    {
        $written = $this->packages->get(App::path(), (string) App::environment(), 'doctrine_migrations', []);
        $written = is_array($written) ? $written : [];
        $storage = $written['storage']['table_storage'] ?? [];
        $settings = ['folders' => [], 'classes' => array_values(array_filter((array) ($written['migrations'] ?? []), 'is_string')), 'nested' => is_string($written['organize_migrations'] ?? null)];

        foreach ((array) ($written['migrations_paths'] ?? []) as $namespace => $path) {
            $path = is_string($path) ? str_replace('%kernel.project_dir%', App::path(), $path) : '';

            // `@SomeBundle/…` is a folder only the kernel knows.
            if ($path !== '' && !str_contains($path, '%') && $path[0] !== '@') {
                $settings['folders'][trim((string) $namespace, '\\')] = preg_match('#^([/\\\\]|[A-Za-z]:)#', $path) === 1 ? $path : App::path($path);
            }
        }

        foreach (['table' => 'table_name', 'version' => 'version_column_name', 'executed_at' => 'executed_at_column_name', 'execution_time' => 'execution_time_column_name'] as $key => $name) {
            if (is_array($storage) && is_string($storage[$name] ?? null) && $storage[$name] !== '' && !str_contains($storage[$name], '%')) {
                $settings[$key] = $storage[$name];
            }
        }

        return $settings;
    }

    /**
     * The migrations that ran, by name; null when there is no table yet.
     *
     * @param array{table: string, version: string, executed_at: string, execution_time: string} $settings
     *
     * @return array<string, array{executed_at: string|null, execution_time: int|null}>|null
     */
    protected function ran(array $settings): ?array
    {
        $object = $this->object($settings['table']);

        if ($object === null) {
            return null;
        }

        $connection = $this->database->connection();
        $ran = [];

        foreach ($connection->fetchAllAssociative('select * from '.$this->reader->quoteTable($this->databases->engine($connection), $object)) as $row) {
            // Oracle and Db2 answer with the names in capitals.
            $row += array_change_key_case($row);
            $executed = $row[$settings['executed_at']] ?? null;
            $time = $row[$settings['execution_time']] ?? null;

            $ran[ltrim((string) ($row[$settings['version']] ?? ''), '\\')] = [
                'executed_at' => is_string($executed) && $executed !== '' ? substr($executed, 0, 19) : null,
                'execution_time' => is_numeric($time) ? (int) $time : null,
            ];
        }

        return $ran;
    }

    /**
     * The table the migrations that ran are kept in, as the viewer lists it.
     *
     * @return array{key: string, raw: string, schema: string|null}|null
     */
    public function object(?string $table = null): ?array
    {
        $table ??= $this->settings()['table'];
        $found = null;

        foreach ($this->database->objects() as $key => $object) {
            if ($object['kind'] === 'table' && ($key === $table || $object['raw'] === $table) && ($found === null || $object['schema'] === 'public')) {
                $found = $object;
            }
        }

        return $found;
    }

    /**
     * The migrations the folders hold, by the name Doctrine gives them: the
     * name of the class.
     *
     * @param array{folders: array<string, string>, classes: list<string>, nested: bool} $settings
     *
     * @return array<string, array{path: string, description: string}>
     */
    protected function files(array $settings): array
    {
        $files = [];

        foreach ($settings['folders'] as $namespace => $folder) {
            foreach ($this->paths($folder, $settings['nested']) as $path) {
                $class = $this->read($path);

                if ($class !== null && str_starts_with($class['name'], trim((string) $namespace, '\\').'\\')) {
                    $files[$class['name']] = ['path' => $path, 'description' => $class['description']];
                }
            }
        }

        // A migration named by its class can be anywhere: no file is told for it.
        foreach ($settings['classes'] as $class) {
            $files[ltrim($class, '\\')] ??= ['path' => '', 'description' => ''];
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    protected function paths(string $folder, bool $nested): array
    {
        $folder = rtrim(str_replace('\\', '/', $folder), '/');
        $paths = [];

        // By year, or by year and month: two folders down at most.
        foreach ($nested ? ['', '/*', '/*/*'] : [''] as $depth) {
            $paths = [...$paths, ...(glob($folder.$depth.'/Version*.php') ?: [])];
        }

        return $paths;
    }

    /**
     * The class a file holds and the description it returns, read from its
     * words: loading it would run what is in it.
     *
     * @return array{name: string, description: string}|null
     */
    protected function read(string $path): ?array
    {
        $code = is_readable($path) ? (string) file_get_contents($path, false, null, 0, self::BYTES_PER_FILE) : '';
        $tokens = array_values(array_filter(\PhpToken::tokenize($code), static fn (\PhpToken $token): bool => !$token->isIgnorable()));
        $namespace = $name = $description = '';

        foreach ($tokens as $index => $token) {
            $next = $tokens[$index + 1] ?? null;

            if ($token->is(T_NAMESPACE) && $next !== null) {
                $namespace = $next->text.'\\';
            } elseif ($token->is(T_CLASS) && $name === '' && $next?->is(T_STRING)) {
                // What the migrations of a project have in common is no migration.
                if (($tokens[$index - 1] ?? null)?->is(T_ABSTRACT)) {
                    return null;
                }

                $name = $namespace.$next->text;
            } elseif ($token->is(T_FUNCTION) && $next !== null && strtolower($next->text) === 'getdescription') {
                $description = $this->returned(array_slice($tokens, $index, 40));
            }
        }

        return $name === '' ? null : ['name' => $name, 'description' => $description];
    }

    /**
     * The text a method returns, when it is written there and not computed.
     *
     * @param list<\PhpToken> $tokens
     */
    protected function returned(array $tokens): string
    {
        foreach ($tokens as $index => $token) {
            if (!$token->is(T_RETURN)) {
                continue;
            }

            $text = $tokens[$index + 1] ?? null;

            if ($text === null || !$text->is(T_CONSTANT_ENCAPSED_STRING) || ($tokens[$index + 2] ?? null)?->text !== ';') {
                return '';
            }

            return trim($text->text[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], substr($text->text, 1, -1)) : stripcslashes(substr($text->text, 1, -1)));
        }

        return '';
    }

    /**
     * @param array{executed_at: string|null, execution_time: int|null}|null $execution
     * @param array{path: string, description: string}|null $file
     *
     * @return array{name: string, title: string, date: string|null, state: string, executed_at: string|null, execution_time: int|null, path: string|null, package: string|null}
     */
    protected function describe(string $name, string $state, ?array $execution, ?array $file): array
    {
        $short = substr((string) strrchr('\\'.$name, '\\'), 1);
        $path = $file === null || $file['path'] === '' ? null : $this->relative($file['path']);

        return [
            'name' => $name,
            // What it does, where its description says it.
            'title' => ($file['description'] ?? '') !== '' ? $file['description'] : $short,
            // Version20240517093000: the day it was written.
            'date' => preg_match('/^Version(\d{4})(\d{2})(\d{2})\d*/', $short, $match) === 1 && checkdate((int) $match[2], (int) $match[3], (int) $match[1])
                ? $match[1].'-'.$match[2].'-'.$match[3]
                : null,
            'state' => $state,
            'executed_at' => $execution['executed_at'] ?? null,
            'execution_time' => $execution['execution_time'] ?? null,
            'path' => $path,
            'package' => $path !== null && preg_match('#^vendor/([^/]+/[^/]+)/#', $path, $match) === 1 ? $match[1] : null,
        ];
    }

    /**
     * The path of a migration, from the root of the application where it
     * is inside it.
     */
    protected function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', App::path()), '/').'/';

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
