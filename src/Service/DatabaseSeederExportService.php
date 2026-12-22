<?php

declare(strict_types=1);

namespace Partitura\Service;

use Carbon\Carbon;
use Partitura\Support\App;
use Partitura\Support\Str;
use Partitura\Support\ZipStream;

/**
 * Writes the rows of the database as fixtures of Doctrine: a class for
 * each table that holds any, and one fixture that loads them all in an
 * order where a table is filled after the ones it points at. The rows are
 * read the way the dump reads them — inside one snapshot, a page at a
 * time, what the viewer hides left out unless asked for — and written into
 * the archive as they come, so a large table fills neither the memory nor
 * the disk.
 *
 * They go in through the connection, not through the entities: every
 * table comes back with its own keys, the ones no entity stands for
 * included, and no listener runs. That is why this is a fixture and not a
 * story of Foundry, whose factories make entities. The table of the
 * migrations is left out: its rows are the migrations that ran, which is
 * not for a fixture to say.
 */
class DatabaseSeederExportService
{
    /** The fixture that loads every table. */
    public const ENTRY = 'DatabaseFixtures';

    /** The group it is loaded by. */
    public const GROUP = 'database';

    public function __construct(
        protected DatabaseViewerService $viewer,
        protected DatabaseDumpService $dumps,
        protected DatabaseMigrationExportService $structure,
        protected DatabaseConnections $databases,
        protected DatabaseSchemaReader $reader,
    ) {
    }

    public function filename(): string
    {
        return $this->viewer->fileName().'-fixtures-'.Carbon::now()->format('Y-m-d-His').'.zip';
    }

    /**
     * Write the fixtures into `$zip`, by the path they have in a Symfony
     * project.
     *
     * @return array{tables: int, rows: int, hidden: list<string>, error: string|null}
     */
    public function write(ZipStream $zip, bool $credentials = false): array
    {
        $summary = ['tables' => 0, 'rows' => 0, 'hidden' => [], 'error' => null];
        ['namespace' => $namespace, 'folder' => $folder] = $this->target();
        $classes = [];
        $sequences = [];

        try {
            $tables = [];
            // The class the others extend has the name a table called `table` would get.
            $taken = ['tablerows' => true];

            foreach ($this->structure->tables() as $table) {
                $plan = $this->dumps->plan($table['object'], $credentials);

                if ($plan['columns'] === []) {
                    continue;
                }

                foreach ($plan['hidden'] as $column) {
                    $summary['hidden'][] = $table['name'].'.'.$column;
                }

                $tables[] = $table + ['plan' => $plan, 'class' => $this->className($table['name'], $taken)];
            }

            $this->dumps->within(function () use ($zip, $tables, $namespace, $folder, &$summary, &$classes, &$sequences): void {
                foreach ($tables as $table) {
                    $records = $this->dumps->records($table['object'], $table['plan']);

                    // An empty table has nothing to load.
                    if (!$records->valid()) {
                        continue;
                    }

                    $zip->begin($folder.'/Database/'.$table['class'].'.php');
                    $summary['rows'] += $this->rows($zip, $table, $records, $namespace);
                    $zip->end();

                    $classes[] = $table['class'];
                    ++$summary['tables'];
                }

                $connection = $this->viewer->connection();

                foreach ($this->databases->engine($connection) === 'pgsql' ? $this->reader->sequences($connection) : [] as $sequence) {
                    if ($sequence['last'] !== null) {
                        $sequences[$this->reader->quote('pgsql', $sequence['schema'], $sequence['name'])] = $sequence['last'];
                    }
                }
            });
        } catch (\Throwable $e) {
            $summary['error'] = $this->viewer->failure($e);

            $zip->end();
            $zip->add($folder.'/Database/INCOMPLETE.txt', "The export stopped before the end, so these fixtures are incomplete — the last one may be cut:\n\n".$summary['error']."\n");
        }

        $zip->add($folder.'/Database/TableRows.php', $this->base($namespace));
        $zip->add($folder.'/'.self::ENTRY.'.php', $this->entry($namespace, $classes, $sequences, $summary['hidden'], $credentials));

        return $summary;
    }

    /**
     * Where the fixtures of the project go, and their namespace: the
     * `DataFixtures` folder of its own classes.
     *
     * @return array{namespace: string, folder: string}
     */
    protected function target(): array
    {
        $composer = is_file(App::path('composer.json')) ? json_decode((string) file_get_contents(App::path('composer.json')), true) : null;

        foreach ((array) ($composer['autoload']['psr-4'] ?? []) as $namespace => $folders) {
            foreach ((array) $folders as $folder) {
                if (is_string($folder) && trim($folder, './') === 'src') {
                    return ['namespace' => trim((string) $namespace, '\\').'\\DataFixtures', 'folder' => 'src/DataFixtures'];
                }
            }
        }

        return ['namespace' => 'App\\DataFixtures', 'folder' => 'src/DataFixtures'];
    }

    /**
     * The rows of one table, written as they are read. Returns how many.
     *
     * @param array{name: string, class: string, object: array{key: string, raw: string, schema: string|null}, plan: array{columns: list<array{name: string, nullable: bool, binary: bool, numeric: bool, hidden: bool, distinct: bool, serial: bool, type: string, nothing: bool|int|string|null}>, overriding: bool}} $table
     * @param iterable<int, array<string, mixed>> $records
     */
    protected function rows(ZipStream $zip, array $table, iterable $records, string $namespace): int
    {
        $plan = $table['plan'];
        $serial = array_values(array_filter($plan['columns'], static fn (array $column): bool => $column['serial']));
        $parts = str_contains($table['name'], '.') && $table['object']['schema'] !== null ? [$table['object']['schema'], $table['object']['raw']] : [$table['object']['raw']];

        $zip->append(
            "<?php\n\ndeclare(strict_types=1);\n\nnamespace ".$namespace."\\Database;\n\n"
            ."/**\n * The rows of `".str_replace('*/', '* /', $table['name']).'`, as they were in the database on '.Carbon::now()->format('Y-m-d').'.'
            .($this->dumps->anonymizing() ? " Personal columns are anonymized.\n" : "\n")
            ." */\n"
            .'final class '.$table['class']." extends TableRows\n{\n"
            .'    public const TABLE = ['.implode(', ', array_map(fn (string $part): string => $this->php($part), $parts))."];\n"
            .($serial === [] ? '' : "\n    public const COUNTER = ".$this->php($serial[0]['name']).";\n")
            .($plan['overriding'] ? "\n    public const ALWAYS_COUNTED = true;\n" : '')
            ."\n    protected function rows(): iterable\n    {\n"
        );

        $written = 0;

        foreach ($records as $record) {
            $pairs = [];

            foreach ($plan['columns'] as $column) {
                $value = $this->dumps->exportedValue((string) $table['object']['key'], $column, $record[$column['name']] ?? null, $written + 1);
                $pairs[] = $this->php($column['name']).' => '.$this->value($value, $column['binary'], $this->dumps->storedAsText($record, $column['name']));
            }

            $zip->append('        yield ['.implode(', ', $pairs)."];\n");
            ++$written;
        }

        $zip->append("    }\n}\n");

        return $written;
    }

    /**
     * What the rows of every table have in common: how they go in.
     */
    protected function base(string $namespace): string
    {
        return <<<PHP
        <?php

        declare(strict_types=1);

        namespace {$namespace}\Database;

        use Doctrine\DBAL\Connection;
        use Doctrine\DBAL\ParameterType;
        use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
        use Doctrine\DBAL\Platforms\SQLServerPlatform;

        /**
         * The rows of one table, put in as they are: with their keys, and past the
         * entities and their listeners.
         */
        abstract class TableRows
        {
            /** The name of the table, with its schema in front where it needs one. */
            public const TABLE = [];

            /** The column that counts by itself. */
            public const COUNTER = null;

            /** Whether PostgreSQL refuses a value for that column unless told. */
            public const ALWAYS_COUNTED = false;

            private const ROWS_PER_INSERT = 100;

            /** The most values one INSERT binds: SQL Server takes 2,100. */
            private const VALUES_PER_INSERT = 2000;

            /**
             * @return iterable<array<string, mixed>>
             */
            abstract protected function rows(): iterable;

            public static function table(Connection \$connection): string
            {
                return implode('.', array_map(\$connection->getDatabasePlatform()->quoteSingleIdentifier(...), static::TABLE));
            }

            public function load(Connection \$connection): void
            {
                \$platform = \$connection->getDatabasePlatform();
                \$table = static::table(\$connection);
                // SQL Server takes a value for a column that counts by itself only when told.
                \$told = static::COUNTER !== null && \$platform instanceof SQLServerPlatform;

                if (\$told) {
                    \$connection->executeStatement('SET IDENTITY_INSERT '.\$table.' ON');
                }

                \$rows = [];

                foreach (\$this->rows() as \$row) {
                    \$rows[] = \$row;

                    if (count(\$rows) === self::ROWS_PER_INSERT || (count(\$rows) + 1) * count(\$row) > self::VALUES_PER_INSERT) {
                        \$this->insert(\$connection, \$table, \$rows);
                        \$rows = [];
                    }
                }

                if (\$rows !== []) {
                    \$this->insert(\$connection, \$table, \$rows);
                }

                if (\$told) {
                    \$connection->executeStatement('SET IDENTITY_INSERT '.\$table.' OFF');
                }

                // PostgreSQL keeps the next number in a sequence, which the rows did not move.
                if (static::COUNTER !== null && \$platform instanceof PostgreSQLPlatform) {
                    \$column = \$platform->quoteSingleIdentifier(static::COUNTER);
                    \$connection->fetchOne(
                        "SELECT setval(pg_get_serial_sequence(?, ?), COALESCE(MAX({\$column}), 1), MAX({\$column}) IS NOT NULL) FROM {\$table}",
                        [\$table, static::COUNTER]
                    );
                }
            }

            /**
             * Bytes: a column of bytes takes them only when they are bound as such.
             *
             * @return array{string}
             */
            protected static function bytes(string \$encoded): array
            {
                return [(string) base64_decode(\$encoded)];
            }

            /**
             * @param  non-empty-list<array<string, mixed>>  \$rows
             */
            private function insert(Connection \$connection, string \$table, array \$rows): void
            {
                \$platform = \$connection->getDatabasePlatform();
                \$columns = array_map(\$platform->quoteSingleIdentifier(...), array_keys(\$rows[0]));
                \$values = [];
                \$types = [];

                foreach (\$rows as \$row) {
                    foreach (\$row as \$value) {
                        \$values[] = is_array(\$value) ? \$value[0] : \$value;
                        \$types[] = match (true) {
                            is_array(\$value) => ParameterType::BINARY,
                            \$value === null => ParameterType::NULL,
                            is_bool(\$value) => ParameterType::BOOLEAN,
                            is_int(\$value) => ParameterType::INTEGER,
                            default => ParameterType::STRING,
                        };
                    }
                }

                \$connection->executeStatement(
                    'INSERT INTO '.\$table.' ('.implode(', ', \$columns).')'
                    .(static::ALWAYS_COUNTED && \$platform instanceof PostgreSQLPlatform ? ' OVERRIDING SYSTEM VALUE' : '')
                    .' VALUES '.implode(', ', array_fill(0, count(\$rows), '('.implode(', ', array_fill(0, count(\$columns), '?')).')')),
                    \$values,
                    \$types
                );
            }
        }

        PHP;
    }

    /**
     * @param list<string> $classes
     * @param array<string, int> $sequences
     * @param list<string> $hidden
     */
    protected function entry(string $namespace, array $classes, array $sequences, array $hidden, bool $credentials): string
    {
        $connection = $this->viewer->describe();
        $about = [
            'Every row of `'.$connection['database'].'` ('.$connection['driver_label'].'), as it was on '.Carbon::now()->utc()->format('Y-m-d H:i').' UTC.',
            'The tables are expected to be there and empty, as the migrations leave them, and',
            '`--append` keeps Doctrine from emptying what is mapped first:',
            '',
            '    php bin/console doctrine:fixtures:load --group='.self::GROUP.' --append',
        ];

        if ($credentials) {
            array_push($about, '', 'Passwords, tokens, and secrets are in these files. Keep them private.');
        } elseif ($hidden !== []) {
            array_push($about, '', 'Passwords, tokens, and secrets were left out — written as null, or as nothing where', 'null is not allowed, and as hidden-N, one for each row, where the column is unique:', '', ...array_map(static fn (string $column): string => '    '.$column, $hidden));
        }

        if ($this->dumps->anonymizing()) {
            array_push($about, '', 'Personal columns are anonymized, from the map in .partitura/anonymization.yaml.');
        }

        $calls = implode('', array_map(static fn (string $class): string => '        Database\\'.$class."::class,\n", $classes));
        $counters = implode('', array_map(fn (string $name): string => '        '.$this->php($name).' => '.$sequences[$name].",\n", array_keys($sequences)));
        $about = implode("\n", array_map(static fn (string $line): string => rtrim(' * '.str_replace('*/', '* /', $line)), $about));
        $entry = self::ENTRY;
        $group = self::GROUP;

        return <<<PHP
        <?php

        declare(strict_types=1);

        namespace {$namespace};

        use Doctrine\Bundle\FixturesBundle\Fixture;
        use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
        use Doctrine\DBAL\Connection;
        use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
        use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
        use Doctrine\DBAL\Platforms\SQLitePlatform;
        use Doctrine\DBAL\Platforms\SQLServerPlatform;
        use Doctrine\ORM\EntityManagerInterface;
        use Doctrine\Persistence\ObjectManager;

        /**
        {$about}
         */
        final class {$entry} extends Fixture implements FixtureGroupInterface
        {
            /** A table comes after the ones it points at. */
            private const TABLES = [
        {$calls}    ];

            /** The sequences of PostgreSQL no column owns, with the number each was at. */
            private const SEQUENCES = [
        {$counters}    ];

            public static function getGroups(): array
            {
                return ['{$group}'];
            }

            public function load(ObjectManager \$manager): void
            {
                if (! \$manager instanceof EntityManagerInterface) {
                    throw new \LogicException('These rows go in through a connection of Doctrine DBAL.');
                }

                \$manager->getConnection()->transactional(function (Connection \$connection): void {
                    // The check of the foreign keys is off meanwhile, or waits for the end, for
                    // the tables that point at each other or at themselves.
                    [\$before, \$after] = \$this->unchecked(\$connection);

                    foreach (\$before as \$statement) {
                        \$connection->executeStatement(\$statement);
                    }

                    try {
                        foreach (self::TABLES as \$rows) {
                            (new \$rows)->load(\$connection);
                        }
                    } finally {
                        // PostgreSQL takes nothing more after an error: it undoes these by itself.
                        if (! \$connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
                            \$this->run(\$connection, \$after);
                        }
                    }

                    if (\$connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
                        \$this->run(\$connection, \$after);

                        foreach (self::SEQUENCES as \$sequence => \$number) {
                            \$connection->fetchOne('SELECT setval(?, ?)', [\$sequence, \$number]);
                        }
                    }
                });
            }

            /**
             * @param  list<string>  \$statements
             */
            private function run(Connection \$connection, array \$statements): void
            {
                foreach (\$statements as \$statement) {
                    \$connection->executeStatement(\$statement);
                }
            }

            /**
             * What lets the keys be, and what puts them back.
             *
             * @return array{list<string>, list<string>}
             */
            private function unchecked(Connection \$connection): array
            {
                \$platform = \$connection->getDatabasePlatform();

                if (\$platform instanceof AbstractMySQLPlatform) {
                    // Without the mode, a key of 0 would get the next number.
                    return [
                        ["SET @was_mode = @@SQL_MODE, FOREIGN_KEY_CHECKS = 0, SQL_MODE = CONCAT(@@SQL_MODE, ',NO_AUTO_VALUE_ON_ZERO')"],
                        ['SET SQL_MODE = @was_mode, FOREIGN_KEY_CHECKS = 1'],
                    ];
                }

                if (\$platform instanceof SQLitePlatform) {
                    return [['PRAGMA defer_foreign_keys = ON'], []];
                }

                if (\$platform instanceof SQLServerPlatform) {
                    \$tables = array_map(static fn (string \$rows): string => 'ALTER TABLE '.\$rows::table(\$connection), self::TABLES);

                    return [
                        array_map(static fn (string \$table): string => \$table.' NOCHECK CONSTRAINT ALL', \$tables),
                        array_map(static fn (string \$table): string => \$table.' WITH CHECK CHECK CONSTRAINT ALL', \$tables),
                    ];
                }

                if (! \$platform instanceof PostgreSQLPlatform) {
                    return [[], []];
                }

                // PostgreSQL waits only for a key that may wait: they are let to, then put back.
                \$keys = \$connection->fetchFirstColumn(
                    "SELECT 'ALTER TABLE ' || conrelid::regclass || ' ALTER CONSTRAINT ' || quote_ident(conname) FROM pg_constraint "
                    ."WHERE contype = 'f' AND NOT condeferrable AND conparentid = 0 AND connamespace::regnamespace::text NOT IN ('pg_catalog', 'information_schema')"
                );

                return [
                    [...array_map(static fn (string \$key): string => \$key.' DEFERRABLE', \$keys), 'SET CONSTRAINTS ALL DEFERRED'],
                    ['SET CONSTRAINTS ALL IMMEDIATE', ...array_map(static fn (string \$key): string => \$key.' NOT DEFERRABLE', \$keys)],
                ];
            }
        }

        PHP;
    }

    /**
     * A value as PHP writes it. Bytes go through base64, so the file
     * stays text whatever the column holds.
     */
    protected function value(mixed $value, bool $binary, bool $asText): string
    {
        // PostgreSQL hands a bytea column over as a stream.
        if (is_resource($value)) {
            $value = (string) stream_get_contents($value);
        }

        if ($value === null || is_bool($value) || is_int($value)) {
            return $this->php($value);
        }

        if (is_float($value)) {
            return is_finite($value) ? var_export($value, true) : $this->php(is_nan($value) ? 'NaN' : ($value > 0 ? 'Infinity' : '-Infinity'));
        }

        $string = is_scalar($value) ? (string) $value : (string) json_encode($value);
        $isText = mb_check_encoding($string, 'UTF-8');

        // SQLite may hold text in a column of bytes, and finds it again only as text.
        if ($asText) {
            return $isText ? $this->php($string) : 'base64_decode('.$this->php(base64_encode($string)).')';
        }

        return $binary || !$isText ? 'self::bytes('.$this->php(base64_encode($string)).')' : $this->php($string);
    }

    protected function php(mixed $value): string
    {
        if (!is_string($value)) {
            return is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? 'null' : var_export($value, true));
        }

        // A carriage return, or any other control character, written out:
        // an editor or git would change it, or not show it.
        if (preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $value) === 1) {
            return '"'.preg_replace_callback(
                '/[\x00-\x1F\x7F"$\\\\]/',
                static fn (array $match): string => match ($match[0]) {
                    "\n" => '\n',
                    "\r" => '\r',
                    "\t" => '\t',
                    '"', '$', '\\' => '\\'.$match[0],
                    default => sprintf('\x%02X', ord($match[0])),
                },
                $value
            ).'"';
        }

        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }

    /**
     * @param array<string, true> $taken
     */
    protected function className(string $table, array &$taken): string
    {
        $studly = Str::studly((string) preg_replace('/[^A-Za-z0-9]+/', '_', $table));
        $studly = $studly === '' || ctype_digit($studly[0]) ? 'Table'.$studly : $studly;
        $class = $studly.'Rows';

        for ($number = 2; isset($taken[strtolower($class)]); ++$number) {
            $class = $studly.$number.'Rows';
        }

        $taken[strtolower($class)] = true;

        return $class;
    }
}
